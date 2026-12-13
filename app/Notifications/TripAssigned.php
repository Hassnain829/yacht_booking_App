<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesCaptainTrip;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The team gave a captain a trip directly (PLAN §7.8, 8.2): the dashboard, the bell and an email. The captain presses
 * Acknowledge so the team knows it was seen. The reference only, never the guest's name (R6).
 */
class TripAssigned extends Notification implements ShouldQueue
{
    use DescribesCaptainTrip, Queueable, SkipsDeletedAccounts;

    public function __construct(public Booking $booking, public bool $reminder = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(($this->reminder ? 'Please acknowledge your trip: ' : 'You have a new trip: ').$this->tripWhen($this->booking))
            ->line($this->reminder
                ? 'Our team gave you this trip and hasn\'t seen your acknowledgement yet.'
                : 'Our team gave you this trip.')
            ->line('**Trip:** '.$this->tripLine($this->booking));
        if (filled($this->booking->captain_notes)) {
            $mail->line('**Notes from our team:** '.$this->booking->captain_notes);
        }

        return $mail->action('Open the trip and acknowledge', route('captain.trips.show', $this->booking))
            ->line('Can\'t take it? Open the trip and give it back, or call us.');
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->reminder ? 'Please acknowledge your trip' : 'You have a new trip',
            'body' => $this->tripWhen($this->booking).' · '.$this->booking->reference,
            'url' => route('captain.trips.show', $this->booking),
            'icon' => 'calendar-check',
        ];
    }
}
