<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\IntroducesCaptain;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The guest is told who their captain is once one of ours takes the trip (PLAN §11 "captain assigned", 8.3). */
class YourCaptain extends Notification implements ShouldQueue
{
    use IntroducesCaptain, Queueable;

    public function __construct(public Booking $booking) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking->loadMissing('boat');
        $start = $booking->starts_at->setTimezone(config('app.display_timezone'));

        return $this->captainLines((new MailMessage)
            ->subject('Meet your captain · '.$booking->reference)
            ->greeting('Hi '.$booking->contact_first_name.',')
            ->line('Your captain for '.$start->format('l, F j').' at '.$start->format('g:i A').' on '.($booking->boat?->title ?? 'your yacht').' is confirmed.'), $booking)
            ->action('View your trip', route('account.trips.show', $booking))
            ->line("Give your booking reference {$booking->reference} at the dock. We'll send a reminder the day before.");
    }
}
