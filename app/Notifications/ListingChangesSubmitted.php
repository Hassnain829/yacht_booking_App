<?php

namespace App\Notifications;

use App\Models\Boat;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The business's note that an owner changed a live boat's price, specs, location or insurance (PLAN 6.6). */
class ListingChangesSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Boat $boat) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Changes to review: {$this->boat->title}")
            ->line("The owner of {$this->boat->title} changed details that need your approval before they go live (".implode(', ', array_keys($this->boat->pending_changes ?? [])).').')
            ->line('The boat stays on the site as it is until you approve the changes.')
            ->action('Review the changes', route('admin.listings.show', $this->boat));
    }
}
