<?php

namespace App\Support\Booking;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;

/**
 * When a guest can report a problem with a trip (PLAN §7.6, 7.4): once it has ended (completed, or confirmed and
 * its end time passed — the trip is marked completed by `bookings:complete` within minutes) and until Settings →
 * complaint window (72 h) after its end. A cancelled trip or a no-show can't be reported. The one rule for the trip
 * page, My trips and ComplaintService.
 */
final class ComplaintWindow
{
    public static function until(Booking $booking): CarbonImmutable
    {
        return CarbonImmutable::parse($booking->ends_at)->addHours(max(0, (int) app(SettingsService::class)->get('complaint_window_hours', 72)));
    }

    public static function isOpen(Booking $booking, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return self::tripRan($booking, $now) && self::until($booking)->greaterThan($now);
    }

    /** The trip ran (so a report about it could have been sent), whether or not the window is still open. */
    public static function tripRan(Booking $booking, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $booking->status === BookingStatus::Completed
            || ($booking->status === BookingStatus::Confirmed && CarbonImmutable::parse($booking->ends_at)->lessThanOrEqualTo($now));
    }
}
