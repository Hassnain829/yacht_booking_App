<?php

namespace App\Notifications;

use App\Models\Boat;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The owner submitted their listing (PLAN 6.3): it's with our team now. */
class ListingSubmitted extends Notification implements ShouldQueue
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
            ->subject("We received your listing: {$this->boat->title}")
            ->greeting("Hi {$notifiable->first_name},")
            ->line("Thanks for listing {$this->boat->title} with Chicago Yacht Booking. Our fleet team reviews new listings within 2 business days.")
            ->line("We check the details, photos and your insurance certificate, and confirm your price for Chicago. We'll email you when your boat is live, or if we need anything else.")
            ->action('View my boats', route('owner.boats.index'));
    }
}
