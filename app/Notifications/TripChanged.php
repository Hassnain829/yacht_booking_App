<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesCaptainTrip;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The team changed the notes for the captain of an upcoming trip (PLAN §7.8, 8.3). The reference only (R6). */
class TripChanged extends Notification implements ShouldQueue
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
        $mail = (new MailMessage)
            ->subject('Trip updated: '.$this->tripWhen($this->booking))
            ->line('Our team updated the notes for one of your trips:')
            ->line('**Trip:** '.$this->tripLine($this->booking));
        if (filled($this->booking->captain_notes)) {
            $mail->line('**Notes from our team:** '.$this->booking->captain_notes);
        }

        return $mail->action('Open the trip', route('captain.trips.show', $this->booking));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Trip notes updated',
            'body' => $this->tripWhen($this->booking).' · '.$this->booking->reference,
            'url' => route('captain.trips.show', $this->booking),
            'icon' => 'file-pen-line',
        ];
    }
}
