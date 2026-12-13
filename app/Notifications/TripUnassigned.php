<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesCaptainTrip;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The team took a trip off a captain (PLAN §7.8, 8.2): reassigned or removed. The reference only (R6). */
class TripUnassigned extends Notification implements ShouldQueue
{
    use DescribesCaptainTrip, Queueable, SkipsDeletedAccounts;

    public function __construct(public Booking $booking) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Trip removed from your schedule: '.$this->tripWhen($this->booking))
            ->line('Our team took this trip off your schedule, so you don\'t need to be at the dock for it:')
            ->line('**Trip:** '.$this->tripLine($this->booking))
            ->action('See your trips', route('captain.trips.index'));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Trip removed from your schedule',
            'body' => $this->tripWhen($this->booking).' · '.$this->booking->reference,
            'url' => route('captain.trips.index'),
            'icon' => 'calendar-x',
        ];
    }
}
