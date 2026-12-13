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
 * A trip is on the captain's schedule (PLAN §7.8): the team gave it directly (8.2 — the captain presses Acknowledge so
 * the team knows it was seen; `reminder` = the nudge when they haven't), or the captain won it by accepting an offer
 * (`accepted`, 8.3 — the confirmation). The dashboard, the bell and an email with the trip as an .ics file (8.3). The
 * reference only, never the guest's name (R6).
 */
class TripAssigned extends Notification implements ShouldQueue
{
    use DescribesCaptainTrip, Queueable, SkipsDeletedAccounts;

    public function __construct(public Booking $booking, public bool $reminder = false, public bool $accepted = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->accepted) {
            $mail = (new MailMessage)
                ->subject('Trip confirmed: '.$this->tripWhen($this->booking))
                ->line('You accepted this trip offer and the trip is yours:')
                ->line('**Trip:** '.$this->tripLine($this->booking));
            if (filled($this->booking->captain_notes)) {
                $mail->line('**Notes from our team:** '.$this->booking->captain_notes);
            }

            return $this->withCalendar($mail->action('Open the trip', route('captain.trips.show', $this->booking))
                ->line('Can\'t make it after all? Open the trip and give it back in time, or call us.'));
        }

        $mail = (new MailMessage)
            ->subject(($this->reminder ? 'Please acknowledge your trip: ' : 'You have a new trip: ').$this->tripWhen($this->booking))
            ->line($this->reminder
                ? 'Our team gave you this trip and hasn\'t seen your acknowledgement yet.'
                : 'Our team gave you this trip.')
            ->line('**Trip:** '.$this->tripLine($this->booking));
        if (filled($this->booking->captain_notes)) {
            $mail->line('**Notes from our team:** '.$this->booking->captain_notes);
        }

        return $this->withCalendar($mail->action('Open the trip and acknowledge', route('captain.trips.show', $this->booking))
            ->line('Can\'t take it? Open the trip and give it back, or call us.'));
    }

    private function withCalendar(MailMessage $mail): MailMessage
    {
        return $mail->attachData(TripCalendar::forCaptain($this->booking), TripCalendar::filename($this->booking), ['mime' => 'text/calendar']);
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => match (true) {
                $this->accepted => 'Trip confirmed',
                $this->reminder => 'Please acknowledge your trip',
                default => 'You have a new trip',
            },
            'body' => $this->tripWhen($this->booking).' · '.$this->booking->reference,
            'url' => route('captain.trips.show', $this->booking),
            'icon' => 'calendar-check',
        ];
    }
}
