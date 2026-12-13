<?php

namespace App\Notifications;

use App\Enums\CaptainOfferStatus;
use App\Models\CaptainTripOffer;
use App\Notifications\Concerns\DescribesCaptainTrip;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A bell note only (PLAN §11, 8.2): an offer the captain hadn't answered was taken by another captain or withdrawn. */
class TripOfferClosed extends Notification implements ShouldQueue
{
    use DescribesCaptainTrip, Queueable;

    public function __construct(public CaptainTripOffer $offer) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        // "Trip filled" is a bell note only; a withdrawn offer is emailed too (§11, 8.3).
        return $this->offer->status === CaptainOfferStatus::Filled ? ['database'] : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->offer->loadMissing('booking')->booking;

        return (new MailMessage)
            ->subject('Trip offer withdrawn: '.$this->tripWhen($booking))
            ->line('Our team withdrew this trip offer, so there is nothing to answer:')
            ->line('**Trip:** '.$this->tripLine($booking))
            ->action('See your offers', route('captain.offers.index'));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        $offer = $this->offer->loadMissing('booking');

        return [
            'title' => $offer->status === CaptainOfferStatus::Filled ? 'Trip filled' : 'Offer withdrawn',
            'body' => $this->tripWhen($offer->booking).' · '.$offer->booking->reference.($offer->status === CaptainOfferStatus::Filled ? ' was taken by another captain.' : ' is no longer offered.'),
            'url' => route('captain.offers.index'),
            'icon' => 'circle-slash',
        ];
    }
}
