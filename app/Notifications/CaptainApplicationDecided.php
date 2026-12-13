<?php

namespace App\Notifications;

use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the captain (PLAN §11, 8.1): their application was approved, or not (with the team's reason). */
class CaptainApplicationDecided extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public function __construct(public bool $approved, public ?string $reason = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->approved ? 'You are approved to captain with us' : 'Your captain application');

        return $this->approved
            ? $mail->greeting("Welcome aboard, {$notifiable->first_name}!")
                ->line('Your license was checked and your captain account is active. Trip offers will appear in your dashboard, and we email you each one.')
                ->line('Mark the days you can\'t work in Availability, so you only get trips you can take.')
                ->action('Open your dashboard', route('captain.dashboard'))
            : $mail->line('Thank you for applying. We can\'t approve your captain account at the moment.')
                ->line('**Reason:** '.$this->reason)
                ->line('Reply to this email if something changed, for example a renewed license.');
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->approved ? 'Your captain account is approved' : 'Your application was not approved',
            'body' => $this->approved ? 'Trip offers will appear on your dashboard.' : (string) $this->reason,
            'url' => route('captain.dashboard'),
            'icon' => $this->approved ? 'badge-check' : 'circle-x',
        ];
    }
}
