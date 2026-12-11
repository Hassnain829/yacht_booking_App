<?php

namespace App\Notifications;

use App\Models\Boat;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The team didn't approve the changes to the owner's live boat (PLAN 6.6), with the team's note. */
class ListingChangesDeclined extends Notification implements ShouldQueue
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
            ->subject("About your changes: {$this->boat->title}")
            ->greeting("Hi {$notifiable->first_name},")
            ->line("We reviewed your changes to {$this->boat->title} and could not approve them. Your boat stays on the site as it was.")
            ->line('Our note: '.$this->note)
            ->action('Edit your listing', route('listing.edit', $this->boat));
    }
}
