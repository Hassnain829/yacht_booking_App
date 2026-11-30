<?php

namespace App\Notifications;

use App\Models\Boat;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The team asks the owner to change something before the listing can go live (PLAN 6.4), with the team's note. */
class ListingChangesRequested extends Notification implements ShouldQueue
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
        return (new MailMessage)
            ->subject("A few changes for your listing: {$this->boat->title}")
            ->greeting("Hi {$notifiable->first_name},")
            ->line("We reviewed {$this->boat->title} and need a few changes before it can go live.")
            ->line('Our note: '.$this->note)
            ->action('Update my listing', route('listing.edit', $this->boat))
            ->line('Submit it again when you are done and we will take another look.');
    }
}
