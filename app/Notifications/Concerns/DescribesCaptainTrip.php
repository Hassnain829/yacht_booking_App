<?php

namespace App\Notifications\Concerns;

use App\Models\Booking;
use Illuminate\Support\Str;

/**
 * A trip as captains are told about it (PLAN §7.8, R6): when, where, the boat, guests and the booking reference —
 * never the guest's name, phone or email (the captain sees the name only in their dashboard).
 */
trait DescribesCaptainTrip
{
    protected function tripWhen(Booking $booking): string
    {
        $tz = config('app.display_timezone');
        $start = $booking->starts_at->setTimezone($tz);

        return $start->format('D, M j').' · '.$start->format('g:i A').' – '.$booking->ends_at->setTimezone($tz)->format('g:i A');
    }

    /** "Sat, Jun 5 · 6:00 PM – 9:00 PM on The Azure (Monroe Harbor), 8 guests, CYB-7K3P9Q". */
    protected function tripLine(Booking $booking): string
    {
        $booking->loadMissing('boat.harbor');
        $boat = $booking->boat?->title ?? 'the boat';
        $harbor = $booking->boat?->harbor?->name;

        return $this->tripWhen($booking).' (Chicago time) on '.$boat.($harbor ? " ({$harbor})" : '')
            .", {$booking->guests} ".Str::plural('guest', $booking->guests).", {$booking->reference}";
    }
}
