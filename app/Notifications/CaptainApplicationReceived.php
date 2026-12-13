<?php

namespace App\Notifications;

use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To a captain who applied (PLAN §11, 8.1): we have it, the team reviews it. */
class CaptainApplicationReceived extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('We received your captain application')
            ->greeting("Thanks, {$notifiable->first_name}!")
            ->line('Our team checks every license before a captain takes trips with us. We will email you as soon as it is reviewed.')
            ->action('See your application', route('captain.dashboard'));
    }
}
