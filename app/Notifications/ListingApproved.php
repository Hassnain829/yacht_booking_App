<?php

namespace App\Notifications;

use App\Models\Boat;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The team approved the owner's listing and it's live (PLAN 6.4). */
class ListingApproved extends Notification implements ShouldQueue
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
            ->subject("Your boat is live: {$this->boat->title}")
            ->greeting("Hi {$notifiable->first_name},")
            ->line("Good news: {$this->boat->title} is approved and now bookable on Chicago Yacht Booking.")
            ->line('Your price: '.Money::format((int) $this->boat->hourly_rate_cents, 'never').' an hour, '.$this->boat->min_hours.' hours minimum.')
            ->action('See your boat', route('yachts.show', $this->boat->slug))
            ->line('You can block dates and follow your bookings from your owner dashboard.');
    }
}
