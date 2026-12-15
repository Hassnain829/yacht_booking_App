<?php

namespace App\Support\Admin;

use App\Enums\BookingStatus;
use App\Enums\CaptainAssignedVia;
use App\Enums\CaptainSource;
use App\Enums\RefundStatus;
use App\Models\Booking;
use Carbon\CarbonImmutable;

/**
 * 10.B.6: the one thing the team should do next on a booking's page (Admin → Bookings → a booking), in plain words,
 * with where to do it. Read only — it decides nothing; the page's own forms do the work. Checked in priority order:
 * money first (a dispute, a refund waiting, a guest who paid after the time was taken), then the captain, then the
 * trip's own state. The booking needs `refunds`, `disputes` and `captainOffers` loaded.
 */
class BookingNextStep
{
    /**
     * @return array{tone: 'danger'|'warning'|'info'|'success'|'muted', icon: string, title: string, text: string, action: ?string, href: ?string, modal: ?string}
     */
    public static function for(Booking $booking, bool $staffable, bool $canRefund, int $refundableCents, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $tz = config('app.display_timezone');
        $step = fn (string $tone, string $icon, string $title, string $text, ?string $action = null, ?string $href = null, ?string $modal = null): array => compact('tone', 'icon', 'title', 'text', 'action', 'href', 'modal');

        $dispute = $booking->disputes->first(fn ($dispute) => $dispute->isOpen());
        if ($dispute) {
            $due = $dispute->evidence_due_by ? ' Evidence is due '.$dispute->evidence_due_by->setTimezone($tz)->format('M j, g:i A').'.' : '';

            return $step('danger', 'shield-alert', 'The guest’s bank opened a card dispute', 'Answer it in the Stripe dashboard with the booking details and any messages.'.$due, 'See the dispute', '#disputes');
        }

        $requested = $booking->refunds->firstWhere('status', RefundStatus::Requested);
        if ($requested && $canRefund) {
            return $step('warning', 'hand-coins', 'The guest asked for a refund', 'They cancelled online. By the policy they get '.money($requested->amount_cents, 'always').'. Approve it (you can change the amount) or decline it with a reason — no money goes back until you decide.', 'Decide the refund', '#refunds');
        }

        if ($booking->admin_notes && str_contains($booking->admin_notes, 'refund the guest') && $refundableCents > 0 && $canRefund) {
            return $step('danger', 'circle-alert', 'This guest paid after the time was taken', 'The trip could not be confirmed. Refund what they paid.', 'Refund', null, 'booking-refund');
        }

        if ($booking->status === BookingStatus::Hold) {
            $ends = $booking->hold_expires_at?->setTimezone($tz)->format('g:i A');

            return $step('info', 'hourglass', 'Waiting for the guest to pay', 'The time is held for them'.($ends ? ' until '.$ends : '').'. Nothing to do: it is confirmed when the payment goes through, or the time frees itself.');
        }

        if ($booking->status === BookingStatus::Confirmed && $booking->starts_at->greaterThan($now)) {
            $when = $booking->starts_at->setTimezone($tz)->format('l, M j \a\t g:i A');

            if ($booking->captain_source === CaptainSource::Platform && $booking->captain_id === null) {
                $open = $booking->captainOffers->filter(fn ($offer) => $offer->isOpen());
                if ($open->isNotEmpty()) {
                    $by = $open->sortBy(fn ($offer) => $offer->expires_at->getTimestamp())->first()->expires_at->setTimezone($tz)->format('M j, g:i A');

                    return $step('info', 'send', 'Offers are out to '.$open->count().' '.str('captain')->plural($open->count()), 'The first to accept gets the trip. If nobody answers by '.$by.', send new offers or give it to one captain.', 'See the offers', '#captain');
                }

                return $step('warning', 'ship-wheel', 'This trip needs a captain', 'Send offers to the captains who are free (the first to accept gets it) or give it to one captain directly.', $staffable ? 'Find a captain' : null, $staffable ? '#captain' : null);
            }

            if ($booking->captain_id !== null && $booking->captain_acknowledged_at === null && $booking->captain_assigned_via === CaptainAssignedVia::Direct) {
                return $step('warning', 'bell-ring', 'The captain hasn’t confirmed they saw the trip', 'You gave it to them directly. Send it again, or call them.', $staffable ? 'Captain' : null, $staffable ? '#captain' : null);
            }

            $who = $booking->captain_source === CaptainSource::Owner ? 'the boat’s owner captains it' : 'the captain has it';

            return $step('success', 'circle-check', 'All set', 'Paid, and '.$who.'. The trip is '.$when.'; the guest gets a reminder before it.');
        }

        return match ($booking->status) {
            BookingStatus::Confirmed => $step('muted', 'clock', 'The trip has run', 'It is marked completed automatically. Nothing to do.'),
            BookingStatus::Completed => $step('success', 'flag', 'Trip completed', 'The guest can report a problem for a short time after the trip (Admin → Complaints). Nothing to do.'),
            BookingStatus::Cancelled => $step('muted', 'circle-x', 'Cancelled', $booking->amount_refunded_cents > 0 ? money($booking->amount_refunded_cents, 'always').' went back to the guest. Nothing to do.' : 'Nothing to do.'),
            BookingStatus::Expired => $step('muted', 'timer-off', 'The hold ran out', 'The guest didn’t pay in time, so the time was freed. Nothing to do.'),
            BookingStatus::NoShow => $step('muted', 'user-x', 'The guest didn’t show up', 'Nothing to do.'),
            default => $step('muted', 'info', $booking->status->label(), 'Nothing to do.'),
        };
    }

    /**
     * The trip's steps for the progress line: booked → paid → captain → trip → done (a cancelled, expired or no-show
     * trip stops where it ended).
     *
     * @return list<array{label: string, state: 'done'|'current'|'todo'|'stopped'}>
     */
    public static function progress(Booking $booking, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $paid = $booking->amount_paid_cents > 0;
        $captain = $booking->captain_source === CaptainSource::Owner || $booking->captain_id !== null;
        $ran = in_array($booking->status, [BookingStatus::Completed, BookingStatus::NoShow], true)
            || ($booking->status === BookingStatus::Confirmed && $booking->ends_at->lessThanOrEqualTo($now));
        $done = [true, $paid, $captain, $ran, $booking->status === BookingStatus::Completed];
        $labels = ['Booked', 'Paid', 'Captain', 'Trip day', 'Completed'];
        $stopped = in_array($booking->status, [BookingStatus::Cancelled, BookingStatus::Expired, BookingStatus::NoShow], true);

        $steps = [];
        $current = false;
        foreach ($labels as $i => $label) {
            $state = $done[$i] ? 'done' : 'todo';
            if (! $done[$i] && ! $current) {
                $state = $stopped ? 'stopped' : 'current';
                $current = true;
            }
            $steps[] = ['label' => $label, 'state' => $state];
        }

        return $steps;
    }
}
