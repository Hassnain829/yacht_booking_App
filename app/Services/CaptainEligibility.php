<?php

namespace App\Services;

use App\Enums\CaptainApplicationStatus;
use App\Enums\UserStatus;
use App\Models\Booking;
use App\Models\Captain;
use Illuminate\Support\Collection;

/**
 * Who may be offered or given a trip (PLAN §7.8, 8.2). Every check must pass:
 *
 *  1. the profile is approved and switched on, not in the Trash, and its login is active;
 *  2. the license is valid on the trip day;
 *  3. the license carries the trip's guests (an OUPV "six-pack" captain at most 6);
 *  4. no other trip of theirs (+ the turnaround) and no day off touches the trip (AvailabilityService).
 *
 * The admin sees every captain in the request and assign forms; ineligible ones are greyed out with the reason.
 * CaptainOfferService asks again under the locks before anything is written.
 */
class CaptainEligibility
{
    public function __construct(private AvailabilityService $availability) {}

    /** Why this captain can't take the trip now, or null when they can. */
    public function problem(Captain $captain, Booking $booking): ?string
    {
        $captain->loadMissing('user');
        $user = $captain->user;

        $account = match (true) {
            $captain->trashed() => 'In the Trash',
            $user === null => $captain->invited_at === null ? 'No login yet: send an invite' : 'Invite not accepted yet',
            $user->trashed() => 'Account closed',
            $user->status !== UserStatus::Active => 'Account '.strtolower($user->status->label()),
            $captain->application_status === CaptainApplicationStatus::Pending => 'Application waiting for review',
            $captain->application_status !== CaptainApplicationStatus::Approved => 'Not approved',
            ! $captain->is_active => 'Switched off',
            default => null,
        };
        if ($account !== null) {
            return $account;
        }

        // Dates compared as Chicago calendar days: a license valid "until Jan 10" covers an evening trip that day.
        $tripDay = $booking->starts_at->setTimezone(config('app.display_timezone'))->toDateString();
        if ($captain->license_expires_on !== null && $captain->license_expires_on->toDateString() < $tripDay) {
            return 'License expires before the trip';
        }
        if ($booking->guests > $captain->max_passengers_licensed) {
            return "Licensed for {$captain->max_passengers_licensed} guests (this trip has {$booking->guests})";
        }

        $busy = $this->availability->captainBusyIntervals($captain, $booking->starts_at, $booking->ends_at, $booking);
        foreach ($busy as $interval) {
            if ($interval['starts_at']->lessThan($booking->ends_at) && $interval['ends_at']->greaterThan($booking->starts_at)) {
                return $interval['kind'] === 'off' ? 'Day off' : 'Has another trip then';
            }
        }

        return null;
    }

    /**
     * Every captain the team could pick for a trip, each with its problem (null = eligible): eligible first, then
     * by name. The Trash is left out.
     *
     * @return Collection<int, array{captain: Captain, problem: ?string}>
     */
    public function forBooking(Booking $booking): Collection
    {
        return Captain::query()->with('user')->orderBy('name')->get()
            ->map(fn (Captain $captain) => ['captain' => $captain, 'problem' => $this->problem($captain, $booking)])
            ->sortBy(fn (array $row) => ($row['problem'] === null ? '0' : '1').mb_strtolower($row['captain']->name))
            ->values();
    }

    /** What the captain is paid for this trip (R13): pay rate × hours, as shown on the offer. */
    public function payFor(Captain $captain, Booking $booking): int
    {
        return max(0, (int) $captain->pay_rate_cents) * max(0, (int) $booking->hours);
    }
}
