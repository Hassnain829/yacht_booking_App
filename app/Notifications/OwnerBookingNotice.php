<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * A boat owner hears about a booking on their boat (PLAN §11, 9.3): a new paid booking, or a cancelled one. The
 * guest's first name only — never their phone or email (D24); the team handles contact. Mirrored to the owner's bell.
 */
class OwnerBookingNotice extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public const BOOKED = 'booked';

    public const CANCELLED = 'cancelled';

    public function __construct(public Booking $booking, public string $kind) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking->loadMissing(['boat', 'experience']);
        $start = $b->starts_at->setTimezone(config('app.display_timezone'));
        $when = $start->format('D, M j').' · '.$start->format('g:i A').' – '.$b->ends_at->setTimezone(config('app.display_timezone'))->format('g:i A');
        $boat = $b->boat?->title ?? 'your boat';

        $mail = (new MailMessage)
            ->subject(($this->kind === self::BOOKED ? 'New booking: ' : 'Booking cancelled: ').$boat.' · '.$start->format('M j'))
            ->line($this->kind === self::BOOKED
                ? "{$boat} was just booked and paid in full."
                : "The trip on {$boat} was cancelled, so the time is free again.")
            ->line("**Trip:** {$when} (Chicago time) · {$b->hours} ".Str::plural('hr', $b->hours)." · {$b->guests} ".Str::plural('guest', $b->guests))
            ->line('**Guest:** '.($b->contact_first_name ?: 'Guest').' · '.($b->experience?->name ?? 'Private charter').' · '.$b->reference);

        return $mail->action('See your bookings', route('owner.bookings.index'))
            ->line($this->kind === self::BOOKED
                ? 'Your earnings show as pending and become available 72 hours after the trip.'
                : 'Any earnings from this trip are adjusted on your statement when the guest\'s refund goes through.');
    }
}
