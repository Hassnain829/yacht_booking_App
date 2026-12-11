<?php

namespace App\Notifications;

use App\Models\Boat;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The owner's insurance policy ends soon (PLAN 6.6, the nightly insurance check): renew it before bookings stop. */
class InsuranceExpiringSoon extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public function __construct(public Boat $boat) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expires = $this->boat->insurance?->expires_on?->format('F j, Y') ?? 'soon';

        return (new MailMessage)
            ->subject("Your boat insurance ends {$expires}: {$this->boat->title}")
            ->greeting("Hi {$notifiable->first_name},")
            ->line("The insurance policy for {$this->boat->title} ends on {$expires}. Upload your renewed policy and its certificate so your boat keeps taking bookings.")
            ->line('If it expires, guests can no longer book your boat until our team checks the new policy.')
            ->action('Update my insurance', route('listing.edit', ['boat' => $this->boat, 'step' => 'policy']));
    }
}
