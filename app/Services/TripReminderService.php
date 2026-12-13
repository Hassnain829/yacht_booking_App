<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\CaptainOfferStatus;
use App\Enums\CaptainSource;
use App\Models\Booking;
use App\Models\Captain;
use App\Notifications\CaptainTripReminder;
use App\Notifications\TripReminder;
use App\Notifications\UnstaffedTripsDigest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Trip reminders and the team's unstaffed list (PLAN §11, 8.3).
 *
 *  - About 24 hours before a confirmed trip (`bookings:remind`, every 15 minutes): the guest gets the reminder with
 *    the harbor and their captain, and our captain down for it gets theirs (reference only, R6). Each once, marked
 *    under the booking's row lock. A trip booked — or a captain given it — inside those 24 hours already got its
 *    confirmation email minutes ago, so it is marked as reminded without a second email.
 *  - Every morning (`captains:unstaffed-digest`): the trips in the next 7 days still without one of our captains.
 */
class TripReminderService
{
    public const HOURS_BEFORE = 24;

    public function __construct(private SettingsService $settings) {}

    /** @return array{guests: int, captains: int} reminders sent */
    public function sendDue(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $sent = ['guests' => 0, 'captains' => 0];
        $ids = Booking::query()->where('status', BookingStatus::Confirmed)->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->addHours(self::HOURS_BEFORE))
            ->where(fn ($query) => $query->whereNull('guest_reminded_at')->orWhere(fn ($captain) => $captain->whereNotNull('captain_id')->whereNull('captain_reminded_at')))
            ->orderBy('starts_at')->pluck('id');

        foreach ($ids as $id) {
            [$booking, $guest, $captain] = DB::transaction(function () use ($id, $now) {
                $booking = Booking::query()->whereKey($id)->lockForUpdate()->first();
                if ($booking === null || $booking->status !== BookingStatus::Confirmed || ! $booking->starts_at->isAfter($now)) {
                    return [null, false, false];
                }
                $windowOpens = $booking->starts_at->subHours(self::HOURS_BEFORE);
                $guest = $booking->guest_reminded_at === null && filled($booking->contact_email)
                    && ($booking->confirmed_at === null || $booking->confirmed_at->lessThanOrEqualTo($windowOpens));
                $captain = $booking->captain_id !== null && $booking->captain_reminded_at === null && $booking->captain_source === CaptainSource::Platform
                    && ($booking->captain_assigned_at === null || $booking->captain_assigned_at->lessThanOrEqualTo($windowOpens));
                $booking->forceFill([
                    'guest_reminded_at' => $booking->guest_reminded_at ?? $now,
                    'captain_reminded_at' => $booking->captain_id === null ? null : ($booking->captain_reminded_at ?? $now),
                ])->save();

                return [$booking, $guest, $captain];
            });
            if ($booking === null) {
                continue;
            }
            if ($guest) {
                Notification::route('mail', [$booking->contact_email => trim($booking->contact_first_name.' '.$booking->contact_last_name)])->notify(new TripReminder($booking));
                $sent['guests']++;
            }
            if ($captain) {
                $user = Captain::withTrashed()->with('user')->find($booking->captain_id)?->user;
                if ($user !== null) {
                    $user->notify(new CaptainTripReminder($booking));
                    $sent['captains']++;
                }
            }
        }

        return $sent;
    }

    /** @return int trips listed (nothing is sent when there are none) */
    public function unstaffedDigest(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $bookings = Booking::query()->needsCaptain($now)->where('starts_at', '<=', $now->addDays(7))
            ->with('boat.harbor')->withCount(['captainOffers as open_offers' => fn ($query) => $query->where('status', CaptainOfferStatus::Offered)])
            ->orderBy('starts_at')->get();
        $business = (string) ($this->settings->all()['business_email'] ?? '');
        if ($bookings->isEmpty() || $business === '') {
            return 0;
        }
        Notification::route('mail', $business)->notify(new UnstaffedTripsDigest($bookings));

        return $bookings->count();
    }
}
