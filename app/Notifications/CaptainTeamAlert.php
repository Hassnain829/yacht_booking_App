<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\Captain;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the business (Settings → business email, PLAN §11, 8.1–8.2): something about captains needs the team —
 * offers ran out with no captain, a captain gave a trip back, a trip wasn't acknowledged, license changes to review,
 * or a license expired.
 */
class CaptainTeamAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public const OFFERS_EXPIRED = 'offers_expired';

    public const RELEASED = 'released';

    public const NOT_ACKNOWLEDGED = 'not_acknowledged';

    public const LICENSE_CHANGES = 'license_changes';

    public const LICENSE_EXPIRED = 'license_expired';

    public function __construct(public string $kind, public ?Booking $booking = null, public ?Captain $captain = null, public ?string $note = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $trip = $this->booking ? $this->booking->reference.' on '.$this->booking->starts_at->setTimezone(config('app.display_timezone'))->format('D, M j · g:i A') : '';
        $name = $this->captain?->name ?? 'A captain';
        $mail = new MailMessage;

        return match ($this->kind) {
            self::OFFERS_EXPIRED => $mail->subject("No captain yet: {$trip}")
                ->line("Nobody accepted the offers for {$trip} before the deadline.")
                ->line('Send new offers or give the trip to a captain directly.')
                ->action('Open the booking', route('admin.bookings.show', $this->booking->reference)),
            self::RELEASED => $mail->subject("{$name} gave back {$trip}")
                ->line("{$name} gave back {$trip}. It needs a captain again.")
                ->line('**Their reason:** '.$this->note)
                ->action('Open the booking', route('admin.bookings.show', $this->booking->reference)),
            self::NOT_ACKNOWLEDGED => $mail->subject("Not acknowledged yet: {$trip}")
                ->line("{$name} hasn't acknowledged {$trip} yet. A reminder was sent to them; you may want to call.")
                ->action('Open the booking', route('admin.bookings.show', $this->booking->reference)),
            self::LICENSE_CHANGES => $mail->subject("License changes to review: {$name}")
                ->line("{$name} changed their license details. They apply only once you approve them.")
                ->action('Review the changes', route('admin.captains.edit', $this->captain).'#license-review'),
            default => $mail->subject("License expired: {$name}")
                ->line("{$name}'s license expired. They can't be given trips until it is renewed.")
                ->action('Open the captain', route('admin.captains.edit', $this->captain)),
        };
    }
}
