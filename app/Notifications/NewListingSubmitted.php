<?php

namespace App\Notifications;

use App\Models\Boat;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The business's note of a listing to review (PLAN 6.3), sent to Settings → business email. */
class NewListingSubmitted extends Notification implements ShouldQueue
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
        $boat = $this->boat->loadMissing(['owner', 'insurance']);

        return (new MailMessage)
            ->subject("Listing to review: {$boat->title}")
            ->line(trim(($boat->owner?->first_name ?? '').' '.($boat->owner?->last_name ?? ''))." submitted {$boat->title} ({$boat->length_ft} ft, ".($boat->insurance?->insurance_type === 'commercial' ? 'commercial' : 'recreational').' insurance).')
            ->line('Check the details, photos and insurance certificate, then approve it, ask for changes or reject it.')
            ->action('Open the review', route('admin.listings.show', $boat));
    }
}
