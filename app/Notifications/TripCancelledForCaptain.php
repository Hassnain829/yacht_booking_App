<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesCaptainTrip;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use App\Support\Calendar\TripCalendar;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A trip the captain was down for was cancelled (PLAN §7.8, 8.3): the dashboard, the bell and an email whose .ics
 * removes the trip from their calendar. The reference only (R6) — never why the guest cancelled.
 */
class TripCancelledForCaptain extends Notification implements ShouldQueue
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
            ->subject('Trip cancelled: '.$this->tripWhen($this->booking))
            ->line('This trip was cancelled, so you don\'t need to be at the dock for it:')
            ->line('**Trip:** '.$this->tripLine($this->booking))
            ->action('See your trips', route('captain.trips.index'))
            ->attachData(TripCalendar::forCaptain($this->booking, cancelled: true), TripCalendar::filename($this->booking), ['mime' => 'text/calendar']);
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Trip cancelled',
            'body' => $this->tripWhen($this->booking).' · '.$this->booking->reference,
            'url' => route('captain.trips.index'),
            'icon' => 'calendar-x',
        ];
    }
}
