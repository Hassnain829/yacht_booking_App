<?php

namespace App\Notifications;

use App\Models\CaptainTripOffer;
use App\Notifications\Concerns\DescribesCaptainTrip;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A trip offer (PLAN §7.8, 8.2): the dashboard, the bell and an email. The trip, the pay (R13) and the deadline —
 * the booking reference only, never the guest's name (R6). The first captain to accept gets the trip.
 */
class TripOffered extends Notification implements ShouldQueue
{
    use DescribesCaptainTrip, Queueable, SkipsDeletedAccounts;

    public function __construct(public CaptainTripOffer $offer) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $offer = $this->offer->loadMissing('booking.boat.harbor');
        $deadline = $offer->expires_at->setTimezone(config('app.display_timezone'));

        return (new MailMessage)
            ->subject('Trip offer: '.$this->tripWhen($offer->booking).' · '.Money::format($offer->pay_cents, 'always'))
            ->line('**Trip:** '.$this->tripLine($offer->booking))
            ->line('**Your pay:** '.Money::format($offer->pay_cents, 'always').' (gratuity on top when the guest adds it)')
            ->line('**Answer by:** '.$deadline->format('D, M j · g:i A').' (Chicago time). The first captain to accept gets the trip.')
            ->action('See the offer', route('captain.offers.index').'#offer-'.$offer->ulid);
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        $offer = $this->offer->loadMissing('booking');

        return [
            'title' => 'New trip offer · '.Money::format($offer->pay_cents, 'always'),
            'body' => $this->tripWhen($offer->booking).' · '.$offer->booking->reference,
            'url' => route('captain.offers.index').'#offer-'.$offer->ulid,
            'icon' => 'ship-wheel',
        ];
    }
}
