<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The team's invite to a captain (PLAN §7.8, 8.1), sent to the profile's email: a signed link, valid 7 days, to set a
 * password (or to join with an account they already have). A new invite makes the old link stop working.
 */
class CaptainInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $captainName, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('You are invited to captain with Chicago Yacht Booking')
            ->greeting("Hello {$this->captainName},")
            ->line('Our team added you as a captain. Set up your login to see trip offers, the trips you are given and your days off.')
            ->action('Set up my captain account', $this->url)
            ->line('This link works for 7 days. If you weren\'t expecting it, you can ignore this email.');
    }
}
