<?php

namespace App\Notifications;

use App\Models\Boat;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The team approved the changes to the owner's live boat (PLAN 6.6). */
class ListingChangesApproved extends Notification implements ShouldQueue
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
        return (new MailMessage)
            ->subject("Your changes are live: {$this->boat->title}")
            ->greeting("Hi {$notifiable->first_name},")
            ->line("We approved your changes to {$this->boat->title}. They are live on the site now.")
            ->action('Manage your boat', route('owner.boats.availability', $this->boat));
    }
}
