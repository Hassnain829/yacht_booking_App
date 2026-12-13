<?php

namespace App\Notifications;

use App\Enums\CaptainOfferStatus;
use App\Models\CaptainTripOffer;
use App\Notifications\Concerns\DescribesCaptainTrip;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** A bell note only (PLAN §11, 8.2): an offer the captain hadn't answered was taken by another captain or withdrawn. */
class TripOfferClosed extends Notification implements ShouldQueue
{
    use DescribesCaptainTrip, Queueable;

    public function __construct(public CaptainTripOffer $offer) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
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
