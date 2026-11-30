<?php

namespace App\Notifications;

use App\Models\Boat;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The team can't list the owner's boat (PLAN 6.4), with the team's reason. */
class ListingRejected extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public function __construct(public Boat $boat, public string $note) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $business = config('site.business');

        return (new MailMessage)
            ->subject("About your listing: {$this->boat->title}")
            ->greeting("Hi {$notifiable->first_name},")
            ->line("We reviewed {$this->boat->title} and can't list it on Chicago Yacht Booking.")
            ->line('Our note: '.$this->note)
            ->line('Questions? Call '.($business['phone'] ?? 'us').' or reply to this email.');
    }
}
