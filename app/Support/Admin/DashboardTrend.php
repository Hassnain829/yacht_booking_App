<?php

namespace App\Support\Admin;

use App\Enums\PaymentIntentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Carbon\CarbonImmutable;

/**
 * The admin dashboard's last 30 days (10.B.1): card payments received and trips booked per Chicago day, with the
 * 30 days before for comparison. Grouped here in PHP (no database date functions: MySQL, MariaDB and SQLite alike).
 * Revenue is what AdminSummary::stats() counts too — succeeded card payments (bookings and trip extensions), by the
 * day they were paid, before refunds.
 */
final class DashboardTrend
{
    public const DAYS = 30;

    /**
     * @return array{
     *     days: list<array{date: string, label: string, revenue: int, bookings: int}>,
     *     revenue: int, bookings: int, previous_revenue: int, previous_bookings: int, max_revenue: int
     * }
     */
    public function build(?CarbonImmutable $now = null): array
    {
        $tz = config('app.display_timezone');
        $now = ($now ?? CarbonImmutable::now())->setTimezone($tz);
        $first = $now->startOfDay()->subDays(self::DAYS - 1); // today and the 29 days before it
        $previousFirst = $first->subDays(self::DAYS);
        $end = $now->endOfDay();

        $revenue = Payment::query()
            ->where('status', PaymentIntentStatus::Succeeded)
            ->whereBetween('paid_at', [$previousFirst->utc(), $end->utc()])
            ->get(['amount_cents', 'paid_at'])
            ->groupBy(fn (Payment $payment) => $payment->paid_at->setTimezone($tz)->toDateString())
            ->map(fn ($payments) => (int) $payments->sum('amount_cents'));

        $bookings = Booking::query()
            ->whereNotNull('confirmed_at')
            ->whereBetween('confirmed_at', [$previousFirst->utc(), $end->utc()])
            ->get(['confirmed_at'])
            ->groupBy(fn (Booking $booking) => $booking->confirmed_at->setTimezone($tz)->toDateString())
            ->map->count();

        $days = [];
        $previousRevenue = 0;
        $previousBookings = 0;
        for ($day = $previousFirst; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $key = $day->toDateString();
            if ($day->lessThan($first)) {
                $previousRevenue += $revenue[$key] ?? 0;
                $previousBookings += $bookings[$key] ?? 0;

                continue;
            }
            $days[] = ['date' => $key, 'label' => $day->format('D, M j'), 'revenue' => $revenue[$key] ?? 0, 'bookings' => $bookings[$key] ?? 0];
        }

        return [
            'days' => $days,
            'revenue' => array_sum(array_column($days, 'revenue')),
            'bookings' => array_sum(array_column($days, 'bookings')),
            'previous_revenue' => $previousRevenue,
            'previous_bookings' => $previousBookings,
            'max_revenue' => max([0, ...array_column($days, 'revenue')]),
        ];
    }

    /** "+12%" / "−8%" against the 30 days before, or null when there is nothing to compare with. */
    public static function change(int $current, int $previous): ?string
    {
        if ($previous <= 0) {
            return null;
        }
        $pct = (int) round(($current - $previous) / $previous * 100);

        return ($pct >= 0 ? '+' : '−').abs($pct).'%';
    }
}
