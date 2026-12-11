<?php

namespace App\Notifications;

use App\Models\Boat;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A boat's insurance expired (PLAN 6.6, the nightly insurance check): guests can't book it until the team approves a
 * new policy. To the owner (what to do) and to the business email (what happened).
 */
class InsuranceExpired extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Boat $boat) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return ! ($notifiable instanceof User && $notifiable->trashed());
    }

    public function toMail(object $notifiable): MailMessage
    {
        if (! $notifiable instanceof User) {
            return (new MailMessage)
                ->subject("Insurance expired, bookings off: {$this->boat->title}")
                ->line("The insurance policy for {$this->boat->title} expired, so the boat no longer takes bookings. It is back on when you approve the owner's new policy.")
                ->action('Open the boat', route('admin.listings.show', $this->boat));
        }

        return (new MailMessage)
            ->subject("Your boat insurance expired: {$this->boat->title}")
            ->greeting("Hi {$notifiable->first_name},")
            ->line("The insurance policy for {$this->boat->title} expired, so guests can't book your boat right now. Trips already booked are not affected.")
            ->line('Upload your renewed policy and its certificate. Bookings turn back on as soon as our team checks it.')
            ->action('Update my insurance', route('listing.edit', ['boat' => $this->boat, 'step' => 'policy']));
    }
}
