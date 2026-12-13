<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\CaptainAssignedVia;
use App\Enums\CaptainOfferStatus;
use App\Enums\CaptainSource;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\Captain;
use App\Models\CaptainTripOffer;
use App\Models\User;
use App\Notifications\CaptainTeamAlert;
use App\Notifications\TripAssigned;
use App\Notifications\TripCancelledForCaptain;
use App\Notifications\TripOfferClosed;
use App\Notifications\TripOffered;
use App\Notifications\TripUnassigned;
use App\Notifications\YourCaptain;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Trip offers and captain assignment (PLAN §7.8, 8.2) — the only writer of `captain_trip_offers` and of a booking's
 * captain fields. Every assignment, release and removal writes a booking history line and the audit log.
 *
 * Locks, always in the same order — the captain row, then the booking row, then offers — so:
 *  - two captains pressing Accept in the same second → exactly one gets the trip (the booking row);
 *  - one captain accepting two overlapping trips at once → only the first (the captain row), because the second
 *    sees the first in AvailabilityService::captainBusyIntervals();
 *  - every check (offer open, booking still confirmed and without a captain, captain still eligible) runs again
 *    under the locks before anything is written.
 */
class CaptainOfferService
{
    public function __construct(
        private CaptainEligibility $eligibility,
        private AuditService $audit,
        private SettingsService $settings,
    ) {}

    /**
     * "Request captains" (the team): an offer to every chosen captain who can take the trip (null = all eligible),
     * open until `hours` from now, never past the trip start. Captains who already hold an open offer are skipped.
     *
     * @param  list<string>|null  $captainUlids
     * @return int offers sent
     *
     * @throws ValidationException
     */
    public function request(Booking $booking, User $admin, ?array $captainUlids, int $hours): int
    {
        $offers = DB::transaction(function () use ($booking, $admin, $captainUlids, $hours) {
            $locked = $this->lockBooking($booking);
            if (! $locked->needsCaptain()) {
                throw ValidationException::withMessages(['captains' => $this->whyNoCaptainNeeded($locked)]);
            }
            $now = CarbonImmutable::now();
            $deadline = $now->addHours($hours)->min($locked->starts_at);
            if ($deadline->lessThanOrEqualTo($now->addMinutes(5))) {
                throw ValidationException::withMessages(['hours' => 'The trip starts too soon for offers. Give it to a captain directly.']);
            }

            $captains = Captain::query()->with('user')
                ->when($captainUlids !== null, fn ($query) => $query->whereIn('ulid', $captainUlids))
                ->orderBy('name')->get();
            $holding = CaptainTripOffer::query()->where('booking_id', $locked->getKey())->open()->pluck('captain_id')->all();

            $created = collect();
            foreach ($captains as $captain) {
                if (in_array($captain->getKey(), $holding, true) || $this->eligibility->problem($captain, $locked) !== null) {
                    continue;
                }
                $offer = new CaptainTripOffer;
                $offer->forceFill([
                    'booking_id' => $locked->getKey(),
                    'captain_id' => $captain->getKey(),
                    'status' => CaptainOfferStatus::Offered,
                    'pay_cents' => $this->eligibility->payFor($captain, $locked),
                    'expires_at' => $deadline,
                    'offered_by' => $admin->getKey(),
                ])->save();
                $offer->setRelation('captain', $captain)->setRelation('booking', $locked);
                $created->push($offer);
            }
            if ($created->isEmpty()) {
                throw ValidationException::withMessages(['captains' => $captainUlids === null
                    ? 'No captain can take this trip right now (or they all have the offer already).'
                    : 'None of the chosen captains can take this trip right now (or they have the offer already).']);
            }
            $this->audit->record('booking.captains_requested', $locked, [], [
                'offers' => $created->count(),
                'captains' => $created->map(fn (CaptainTripOffer $offer) => $offer->captain->ulid)->all(),
                'expires_at' => $deadline->toIso8601String(),
            ], actor: $admin);

            return $created;
        });

        foreach ($offers as $offer) {
            $offer->captain->user?->notify(new TripOffered($offer));
        }

        return $offers->count();
    }

    /**
     * A captain accepts an offer: the first to accept gets the trip. Accepting again an offer they already won is
     * a no-op.
     *
     * @throws ValidationException on `offer` with the reason the trip can't be theirs
     */
    public function accept(CaptainTripOffer $offer, Captain $captain): Booking
    {
        [$booking, $closed] = DB::transaction(function () use ($offer, $captain) {
            $lockedCaptain = Captain::query()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            $booking = Booking::query()->whereKey($offer->booking_id)->lockForUpdate()->firstOrFail();
            $offer = CaptainTripOffer::query()->whereKey($offer->getKey())->lockForUpdate()->firstOrFail();
            if ($offer->captain_id !== $lockedCaptain->getKey()) {
                throw ValidationException::withMessages(['offer' => 'This offer is not yours.']);
            }
            if ($offer->status === CaptainOfferStatus::Accepted && $booking->captain_id === $lockedCaptain->getKey()) {
                return [$booking, collect()];
            }

            $problem = match (true) {
                $offer->status === CaptainOfferStatus::Filled, $booking->captain_id !== null => 'This trip was just taken by another captain.',
                $offer->status === CaptainOfferStatus::Withdrawn => 'Our team withdrew this offer.',
                $offer->status === CaptainOfferStatus::Declined => 'You declined this offer.',
                $offer->status !== CaptainOfferStatus::Offered, $offer->expires_at->isPast() => 'This offer expired.',
                ! $booking->needsCaptain() => 'This trip doesn\'t need a captain any more.',
                default => null,
            };
            if ($problem === null && ($why = $this->eligibility->problem($lockedCaptain->load('user'), $booking)) !== null) {
                $problem = 'You can\'t take this trip: '.lcfirst($why).'.';
            }
            if ($problem !== null) {
                throw ValidationException::withMessages(['offer' => $problem]);
            }

            $now = CarbonImmutable::now();
            $offer->forceFill(['status' => CaptainOfferStatus::Accepted, 'responded_at' => $now])->save();
            $this->assignFields($booking, $lockedCaptain, CaptainAssignedVia::Offer, acknowledged: true, payCents: (int) $offer->pay_cents);
            $closed = $this->closeOpenOffers($booking, CaptainOfferStatus::Filled);
            $this->history($booking, "Captain {$lockedCaptain->name} accepted the trip offer.", $captain->user);
            $this->audit->record('booking.captain_assigned', $booking, [], ['captain' => $lockedCaptain->ulid, 'via' => 'offer'], actor: $captain->user);

            return [$booking, $closed->put('won', true)];
        });

        $won = (bool) $closed->pull('won', false);
        $this->tell($closed, fn (CaptainTripOffer $closedOffer) => new TripOfferClosed($closedOffer));
        if ($won) {
            $captain->user?->notify(new TripAssigned($booking, accepted: true)); // 8.3: the confirmation + .ics
            $this->tellGuest($booking);
        }

        return $booking;
    }

    /** A captain declines an open offer (an optional reason for the team). */
    public function decline(CaptainTripOffer $offer, Captain $captain, ?string $reason): void
    {
        DB::transaction(function () use ($offer, $captain, $reason) {
            $offer = CaptainTripOffer::query()->whereKey($offer->getKey())->lockForUpdate()->firstOrFail();
            if ($offer->captain_id !== $captain->getKey()) {
                throw ValidationException::withMessages(['offer' => 'This offer is not yours.']);
            }
            if (! $offer->isOpen()) {
                throw ValidationException::withMessages(['offer' => 'This offer is closed already.']);
            }
            $offer->forceFill([
                'status' => CaptainOfferStatus::Declined,
                'responded_at' => CarbonImmutable::now(),
                'decline_reason' => filled($reason) ? mb_substr(trim((string) $reason), 0, 300) : null,
            ])->save();
        });
    }

    /** The team withdraws every open offer of a trip; those captains get a bell note. @return int offers withdrawn */
    public function withdraw(Booking $booking, User $admin): int
    {
        $closed = DB::transaction(function () use ($booking, $admin) {
            $locked = $this->lockBooking($booking);
            $closed = $this->closeOpenOffers($locked, CaptainOfferStatus::Withdrawn);
            if ($closed->isNotEmpty()) {
                $this->audit->record('booking.offers_withdrawn', $locked, [], ['offers' => $closed->count()], actor: $admin);
            }

            return $closed;
        });
        $this->tell($closed, fn (CaptainTripOffer $offer) => new TripOfferClosed($offer));

        return $closed->count();
    }

    /**
     * Offers past their deadline become expired (`captains:expire-offers`). A trip left with no captain and no open
     * offer alerts the team.
     *
     * @return int offers expired
     */
    public function expireOffers(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $expired = 0;
        $bookings = CaptainTripOffer::query()->where('status', CaptainOfferStatus::Offered)->where('expires_at', '<=', $now)
            ->distinct()->orderBy('booking_id')->pluck('booking_id');

        foreach ($bookings as $bookingId) {
            [$count, $alert] = DB::transaction(function () use ($bookingId, $now) {
                $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->first();
                if ($booking === null) {
                    return [0, null];
                }
                $count = CaptainTripOffer::query()->where('booking_id', $bookingId)->where('status', CaptainOfferStatus::Offered)
                    ->where('expires_at', '<=', $now)->update(['status' => CaptainOfferStatus::Expired->value, 'updated_at' => $now]);
                $stillOpen = CaptainTripOffer::query()->where('booking_id', $bookingId)->where('status', CaptainOfferStatus::Offered)->exists();

                return [$count, $count > 0 && ! $stillOpen && $booking->needsCaptain($now) ? $booking : null];
            });
            $expired += $count;
            if ($alert !== null) {
                $this->notifyTeam(new CaptainTeamAlert(CaptainTeamAlert::OFFERS_EXPIRED, $alert));
            }
        }

        return $expired;
    }

    /**
     * The team gives a trip to a captain directly (a reassignment too). The same checks as an offer; the captain
     * presses Acknowledge. Open offers are withdrawn.
     *
     * @throws ValidationException on `captain`
     */
    public function assign(Booking $booking, Captain $captain, User $admin): void
    {
        [$locked, $previous, $closed] = DB::transaction(function () use ($booking, $captain, $admin) {
            $lockedCaptain = Captain::query()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            $locked = $this->lockBooking($booking);
            if ($locked->status !== BookingStatus::Confirmed || ! $locked->starts_at->isFuture()) {
                throw ValidationException::withMessages(['captain' => 'Only a confirmed trip that hasn\'t started can get a captain.']);
            }
            if ($locked->captain_source !== CaptainSource::Platform) {
                throw ValidationException::withMessages(['captain' => 'The boat\'s owner captains this trip.']);
            }
            if ($locked->captain_id === $lockedCaptain->getKey()) {
                throw ValidationException::withMessages(['captain' => "{$lockedCaptain->name} has this trip already."]);
            }
            $problem = $this->eligibility->problem($lockedCaptain->load('user'), $locked);
            if ($problem !== null) {
                throw ValidationException::withMessages(['captain' => "{$lockedCaptain->name} can't take this trip: ".lcfirst($problem).'.']);
            }

            $previous = $locked->captain_id === null ? null : Captain::withTrashed()->with('user')->find($locked->captain_id);
            $closed = $this->closeOpenOffers($locked, CaptainOfferStatus::Withdrawn);
            $this->assignFields($locked, $lockedCaptain, CaptainAssignedVia::Direct, acknowledged: false, payCents: $this->eligibility->payFor($lockedCaptain, $locked));
            $this->history($locked, $previous
                ? "Captain changed from {$previous->name} to {$lockedCaptain->name}."
                : "Captain {$lockedCaptain->name} assigned by the team.", $admin);
            $this->audit->record('booking.captain_assigned', $locked, ['captain' => $previous?->ulid], ['captain' => $lockedCaptain->ulid, 'via' => 'direct'], actor: $admin);

            return [$locked, $previous, $closed];
        });

        $this->tell($closed, fn (CaptainTripOffer $offer) => new TripOfferClosed($offer));
        $previous?->user?->notify(new TripUnassigned($locked));
        $captain->user?->notify(new TripAssigned($locked));
        $this->tellGuest($locked);
    }

    /** The team sends the assignment email again (a trip given directly and not acknowledged yet). */
    public function resend(Booking $booking, User $admin): void
    {
        $locked = DB::transaction(function () use ($booking, $admin) {
            $locked = $this->lockBooking($booking);
            if ($locked->captain_id === null || $locked->captain_acknowledged_at !== null || $locked->status !== BookingStatus::Confirmed || ! $locked->starts_at->isFuture()) {
                throw ValidationException::withMessages(['captain' => 'There is nothing to resend for this trip.']);
            }
            $locked->forceFill(['captain_notified_at' => CarbonImmutable::now()])->save();
            $this->audit->record('booking.captain_notified', $locked, [], ['captain' => $locked->captain?->ulid], actor: $admin);

            return $locked;
        });
        $locked->captain?->user?->notify(new TripAssigned($locked));
    }

    /** The captain acknowledges a trip they were given (idempotent). */
    public function acknowledge(Booking $booking, Captain $captain): void
    {
        DB::transaction(function () use ($booking, $captain) {
            $locked = $this->lockBooking($booking);
            if ($locked->captain_id !== $captain->getKey() || $locked->status !== BookingStatus::Confirmed) {
                throw ValidationException::withMessages(['trip' => 'This trip is not on your schedule.']);
            }
            if ($locked->captain_acknowledged_at === null) {
                $locked->forceFill(['captain_acknowledged_at' => CarbonImmutable::now()])->save();
                $this->history($locked, "Captain {$captain->name} acknowledged the trip.", $captain->user);
            }
        });
    }

    /**
     * The captain gives a trip back (R12): up to Settings → release hours before the start, with a reason. The trip
     * needs a captain again and the team is alerted. Closer to the start only the team can remove them.
     */
    public function release(Booking $booking, Captain $captain, string $reason): void
    {
        $locked = DB::transaction(function () use ($booking, $captain, $reason) {
            Captain::query()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            $locked = $this->lockBooking($booking);
            if ($locked->captain_id !== $captain->getKey() || $locked->status !== BookingStatus::Confirmed) {
                throw ValidationException::withMessages(['reason' => 'This trip is not on your schedule.']);
            }
            $hours = $this->releaseHours();
            if ($locked->starts_at->lessThan(CarbonImmutable::now()->addHours($hours))) {
                throw ValidationException::withMessages(['reason' => "Trips can be given back up to {$hours} hours before the start. Please call us."]);
            }
            $this->clearCaptain($locked);
            $this->history($locked, "Captain {$captain->name} gave the trip back: ".$reason, $captain->user);
            $this->audit->record('booking.captain_released', $locked, ['captain' => $captain->ulid], ['captain' => null], $reason, $captain->user);

            return $locked;
        });
        $this->notifyTeam(new CaptainTeamAlert(CaptainTeamAlert::RELEASED, $locked, $captain, $reason));
        $captain->user?->notify(new TripUnassigned($locked, released: true)); // 8.3: the captain's confirmation
    }

    /**
     * 8.3: a trip was cancelled (after CancelBooking's commit). Open offers on it are withdrawn (their captains told),
     * and the captain down for it is told, with an .ics that takes it off their calendar. The captain stays on the
     * booking as a record; CaptainTrips hides cancelled trips from them.
     */
    public function bookingCancelled(Booking $booking): void
    {
        [$locked, $closed] = DB::transaction(function () use ($booking) {
            $locked = $this->lockBooking($booking);
            if ($locked->status !== BookingStatus::Cancelled) {
                return [$locked, collect()];
            }
            $closed = $this->closeOpenOffers($locked, CaptainOfferStatus::Withdrawn);
            if ($closed->isNotEmpty()) {
                $this->history($locked, 'Open captain offers withdrawn: the trip was cancelled.', null);
            }

            return [$locked, $closed];
        });
        if ($locked->status !== BookingStatus::Cancelled) {
            return;
        }
        $this->tell($closed, fn (CaptainTripOffer $offer) => new TripOfferClosed($offer));
        if ($locked->captain_id !== null && $locked->ends_at->isFuture()) {
            Captain::withTrashed()->with('user')->find($locked->captain_id)?->user?->notify(new TripCancelledForCaptain($locked));
        }
    }

    /** The team takes a trip off its captain (a sensitive action: reason + password in the request). */
    public function remove(Booking $booking, User $admin, string $reason): void
    {
        [$locked, $previous] = DB::transaction(function () use ($booking, $admin, $reason) {
            $locked = $this->lockBooking($booking);
            if ($locked->captain_id === null) {
                throw ValidationException::withMessages(['action' => 'This trip has no captain.'])->errorBag('sensitive');
            }
            $previous = Captain::withTrashed()->with('user')->find($locked->captain_id);
            $this->clearCaptain($locked);
            $this->history($locked, "Captain {$previous?->name} removed by the team.", $admin);
            $this->audit->record('booking.captain_removed', $locked, ['captain' => $previous?->ulid], ['captain' => null], $reason, $admin);

            return [$locked, $previous];
        });
        if ($locked->status === BookingStatus::Confirmed && $locked->ends_at->isFuture()) {
            $previous?->user?->notify(new TripUnassigned($locked));
        }
    }

    /**
     * Trips given directly and not acknowledged after Settings → acknowledge reminder hours: one reminder to the
     * captain and an alert to the team (`captains:remind-unacknowledged`).
     *
     * @return int reminders sent
     */
    public function remindUnacknowledged(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $hours = max(1, (int) $this->settings->get('captain_ack_reminder_hours', 12));
        $sent = 0;
        $ids = Booking::query()->where('status', BookingStatus::Confirmed)->whereNotNull('captain_id')
            ->where('captain_assigned_via', CaptainAssignedVia::Direct)->whereNull('captain_acknowledged_at')->whereNull('captain_ack_reminded_at')
            ->where('captain_assigned_at', '<=', $now->subHours($hours))->where('starts_at', '>', $now)->orderBy('id')->pluck('id');

        foreach ($ids as $id) {
            $booking = DB::transaction(function () use ($id, $now, $hours) {
                $booking = Booking::query()->whereKey($id)->lockForUpdate()->first();
                if ($booking === null || $booking->captain_id === null || $booking->captain_acknowledged_at !== null || $booking->captain_ack_reminded_at !== null
                    || $booking->captain_assigned_at === null || $booking->captain_assigned_at->greaterThan($now->subHours($hours))) {
                    return null;
                }
                $booking->forceFill(['captain_ack_reminded_at' => $now])->save();

                return $booking;
            });
            if ($booking === null) {
                continue;
            }
            $captain = Captain::withTrashed()->with('user')->find($booking->captain_id);
            $captain?->user?->notify(new TripAssigned($booking, reminder: true));
            $this->notifyTeam(new CaptainTeamAlert(CaptainTeamAlert::NOT_ACKNOWLEDGED, $booking, $captain));
            $sent++;
        }

        return $sent;
    }

    /** Settings → how long before a trip a captain may still give it back (R12). */
    public function releaseHours(): int
    {
        return max(0, (int) $this->settings->get('captain_release_hours', 48));
    }

    private function lockBooking(Booking $booking): Booking
    {
        return Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
    }

    private function whyNoCaptainNeeded(Booking $booking): string
    {
        return match (true) {
            $booking->captain_source === CaptainSource::Owner => 'The boat\'s owner captains this trip.',
            $booking->captain_id !== null => 'This trip has a captain already.',
            $booking->status !== BookingStatus::Confirmed => 'Only a confirmed trip can get a captain.',
            default => 'This trip has started or ended.',
        };
    }

    /** @param  int  $payCents  the captain's pay for the trip, fixed now (8.4: their ledger earning when it runs) */
    private function assignFields(Booking $booking, Captain $captain, CaptainAssignedVia $via, bool $acknowledged, int $payCents): void
    {
        $now = CarbonImmutable::now();
        $booking->forceFill([
            'captain_pay_cents' => max(0, $payCents),
            'captain_reminded_at' => null,
            'captain_id' => $captain->getKey(),
            'captain_assigned_at' => $now,
            'captain_assigned_via' => $via,
            'captain_notified_at' => $now,
            'captain_acknowledged_at' => $acknowledged ? $now : null,
            'captain_ack_reminded_at' => null,
        ])->save();
        $booking->setRelation('captain', $captain);
    }

    private function clearCaptain(Booking $booking): void
    {
        $booking->forceFill([
            'captain_id' => null,
            'captain_assigned_at' => null,
            'captain_assigned_via' => null,
            'captain_notified_at' => null,
            'captain_acknowledged_at' => null,
            'captain_ack_reminded_at' => null,
            'captain_pay_cents' => null,
            'captain_reminded_at' => null,
        ])->save();
        $booking->unsetRelation('captain');
    }

    /** @return Collection<int, CaptainTripOffer> the offers closed (with their captain loaded) */
    private function closeOpenOffers(Booking $booking, CaptainOfferStatus $to): Collection
    {
        $now = CarbonImmutable::now();
        $offers = CaptainTripOffer::query()->with('captain.user')->where('booking_id', $booking->getKey())
            ->where('status', CaptainOfferStatus::Offered)->lockForUpdate()->get();
        foreach ($offers as $offer) {
            $offer->forceFill(['status' => $to, 'responded_at' => $now])->save();
            $offer->setRelation('booking', $booking);
        }

        return $offers;
    }

    /** A line in the booking's history (the status doesn't change). */
    private function history(Booking $booking, string $note, ?User $actor): void
    {
        (new BookingStatusHistory)->forceFill([
            'booking_id' => $booking->getKey(),
            'from_status' => $booking->status->value,
            'to_status' => $booking->status->value,
            'actor_id' => $actor?->getKey(),
            'note' => mb_substr($note, 0, 500),
            'created_at' => now(),
        ])->save();
    }

    /**
     * @param  Collection<int, CaptainTripOffer>  $offers
     * @param  callable(CaptainTripOffer): object  $notification
     */
    private function tell(Collection $offers, callable $notification): void
    {
        foreach ($offers as $offer) {
            $offer->captain?->user?->notify($notification($offer));
        }
    }

    /** 8.3: the guest learns who their captain is (the booking's contact email; reassigning tells them again). */
    private function tellGuest(Booking $booking): void
    {
        if (filled($booking->contact_email) && $booking->starts_at->isFuture()) {
            Notification::route('mail', [$booking->contact_email => trim($booking->contact_first_name.' '.$booking->contact_last_name)])->notify(new YourCaptain($booking));
        }
    }

    private function notifyTeam(object $notification): void
    {
        $business = (string) ($this->settings->all()['business_email'] ?? '');
        if ($business !== '') {
            Notification::route('mail', $business)->notify($notification);
        }
    }
}
