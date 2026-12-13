<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesCaptainTrip;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The team's morning list of trips in the next 7 days that still have no captain (PLAN §11 "unassigned trip within
 * 7 days", 8.3; `captains:unstaffed-digest`). Mail to Settings → business email.
 */
class UnstaffedTripsDigest extends Notification implements ShouldQueue
{
    use DescribesCaptainTrip, Queueable;

    /** @param  Collection<int, Booking>  $bookings */
    public function __construct(public Collection $bookings) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = $this->bookings->count();
        $mail = (new MailMessage)
            ->subject($count.' '.Str::plural('trip', $count).' in the next 7 days without a captain')
            ->line('These confirmed trips still need one of our captains:');
        foreach ($this->bookings as $booking) {
            $mail->line('- '.$this->tripLine($booking).($booking->open_offers > 0 ? " · {$booking->open_offers} open ".Str::plural('offer', (int) $booking->open_offers) : ' · no open offer'));
        }

        return $mail->action('Trips without a captain', route('admin.bookings.index', ['captain' => 'none', 'when' => 'upcoming']));
    }
}
