<?php

namespace App\Support\Captain;

use App\Enums\BookingStatus;
use App\Enums\CaptainAssignedVia;
use App\Enums\CaptainOfferStatus;
use App\Models\Booking;
use App\Models\Captain;
use App\Models\CaptainTripOffer;
use App\Services\CaptainEligibility;
use App\Services\CaptainOfferService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;

/**
 * What a captain's screens show about trips (PLAN §7.8, R6, 8.2) — the only place they read bookings. A captain
 * sees a trip only while they hold an open offer for it or are down for it; anything else is null (→ 404).
 *
 * Whitelisted fields: date and time (Chicago), harbor + map, boat, guests, experience, occasion, the team's notes,
 * the booking reference and the guest's full name (to recognize the group at the dock). Never the guest's phone,
 * email, address or own notes, and no money other than the captain's pay.
 */
final class CaptainTrips
{
    public function __construct(private CaptainEligibility $eligibility, private CaptainOfferService $offers) {}

    /** @return Collection<int, Fluent> open offers on trips that still need a captain, soonest trip first */
    public function openOffers(Captain $captain): Collection
    {
        return CaptainTripOffer::query()->with(['booking.boat.harbor', 'booking.experience'])
            ->where('captain_id', $captain->getKey())->open()
            ->whereHas('booking', fn ($query) => $query->needsCaptain())
            ->get()
            ->sortBy(fn (CaptainTripOffer $offer) => $offer->booking->starts_at->getTimestamp())
            ->map(fn (CaptainTripOffer $offer) => $this->offer($offer))
            ->values();
    }

    /** @return Collection<int, Fluent> the captain's trips ahead (confirmed), soonest first */
    public function upcoming(Captain $captain): Collection
    {
        return $this->trips($captain)->where('status', BookingStatus::Confirmed)->where('ends_at', '>', now())
            ->orderBy('starts_at')->limit(100)->get()->map(fn (Booking $booking) => $this->trip($booking, $captain));
    }

    /** @return Collection<int, Fluent> the captain's trips that ran, newest first */
    public function past(Captain $captain): Collection
    {
        return $this->trips($captain)->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::NoShow])->where('ends_at', '<=', now())
            ->orderByDesc('starts_at')->limit(100)->get()->map(fn (Booking $booking) => $this->trip($booking, $captain));
    }

    /** One trip, if the captain may see it (down for it, or holding an open offer for it); else null. */
    public function find(Captain $captain, string $ulid): ?Fluent
    {
        $booking = Booking::query()->with(['boat.harbor', 'experience'])->where('ulid', $ulid)->first();
        if ($booking === null) {
            return null;
        }
        if ($booking->captain_id === $captain->getKey() && $booking->status !== BookingStatus::Cancelled) {
            return $this->trip($booking, $captain);
        }
        $offer = CaptainTripOffer::query()->where('booking_id', $booking->getKey())->where('captain_id', $captain->getKey())->open()->first();
        if ($offer !== null && $booking->needsCaptain()) {
            return $this->offer($offer->setRelation('booking', $booking));
        }

        return null;
    }

    /** @return array{offers: int, upcoming: int, unacknowledged: int, next: ?Fluent} */
    public function summary(Captain $captain): array
    {
        $upcoming = $this->upcoming($captain);

        return [
            'offers' => $this->openOffers($captain)->count(),
            'upcoming' => $upcoming->count(),
            'unacknowledged' => $upcoming->where('acknowledged', false)->count(),
            'next' => $upcoming->first(),
        ];
    }

    /** @return Builder<Booking> */
    private function trips(Captain $captain)
    {
        return Booking::query()->with(['boat.harbor', 'experience'])->where('captain_id', $captain->getKey());
    }

    private function trip(Booking $booking, Captain $captain): Fluent
    {
        $releaseBy = $booking->starts_at->subHours($this->offers->releaseHours());

        return new Fluent($this->base($booking) + [
            'kind' => 'trip',
            'pay_cents' => $booking->captain_pay_cents ?? $this->eligibility->payFor($captain, $booking), // fixed when they got it (8.4)
            'acknowledged' => $booking->captain_acknowledged_at !== null,
            'assigned_directly' => $booking->captain_assigned_via === CaptainAssignedVia::Direct,
            'upcoming' => $booking->status === BookingStatus::Confirmed && $booking->ends_at->isFuture(),
            'can_release' => $booking->status === BookingStatus::Confirmed && CarbonImmutable::now()->lessThan($releaseBy),
            'release_by' => $releaseBy->setTimezone(config('app.display_timezone')),
            'status_label' => match (true) {
                $booking->status === BookingStatus::Confirmed && $booking->ends_at->isFuture() => $booking->captain_acknowledged_at ? 'Confirmed' : 'Please acknowledge',
                $booking->status === BookingStatus::NoShow => 'Guests didn\'t show',
                default => 'Completed',
            },
        ]);
    }

    private function offer(CaptainTripOffer $offer): Fluent
    {
        return new Fluent($this->base($offer->booking) + [
            'kind' => 'offer',
            'offer' => $offer->ulid,
            'pay_cents' => (int) $offer->pay_cents,
            'expires_at' => $offer->expires_at->setTimezone(config('app.display_timezone')),
            'open' => $offer->status === CaptainOfferStatus::Offered,
        ]);
    }

    /** @return array<string, mixed> */
    private function base(Booking $booking): array
    {
        $tz = config('app.display_timezone');
        $boat = $booking->boat;
        $harbor = $boat?->harbor;
        $query = $harbor ? ($harbor->map_query ?: $harbor->name.' Chicago IL') : null;

        return [
            'ulid' => $booking->ulid,
            'reference' => $booking->reference,
            'guest_name' => trim($booking->contact_first_name.' '.$booking->contact_last_name) ?: 'Guest',
            'starts_at' => $booking->starts_at->setTimezone($tz),
            'ends_at' => $booking->ends_at->setTimezone($tz),
            'hours' => (int) $booking->hours,
            'guests' => (int) $booking->guests,
            'boat' => $boat?->title ?? 'Boat',
            'harbor' => $harbor?->name,
            'address' => $harbor?->address,
            'map_url' => $query ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($query) : null,
            'experience' => $booking->experience?->name ?? 'Private charter',
            'occasion' => $booking->occasion,
            'notes' => $booking->captain_notes,
        ];
    }
}
