<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesCaptainTrip;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The captain's reminder about 24 hours before a trip (PLAN §11, 8.3). The reference only (R6). */
class CaptainTripReminder extends Notification implements ShouldQueue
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
            ->subject('Tomorrow: '.$this->tripWhen($this->booking))
            ->line('A reminder of your next trip:')
            ->line('**Trip:** '.$this->tripLine($this->booking));
        if (filled($this->booking->captain_notes)) {
            $mail->line('**Notes from our team:** '.$this->booking->captain_notes);
        }

        return $mail->action('Open the trip', route('captain.trips.show', $this->booking))
            ->line('The guests will give you the booking reference at the dock. Can\'t make it? Call us right away.');
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Trip tomorrow',
            'body' => $this->tripWhen($this->booking).' · '.$this->booking->reference,
            'url' => route('captain.trips.show', $this->booking),
            'icon' => 'alarm-clock',
        ];
    }
}
