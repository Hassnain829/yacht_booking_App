<?php

namespace App\Support\Admin;

use App\Enums\BookingStatus;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\PaymentIntentStatus;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Refund;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Admin → Reports (10.E): read only, from the records the money already lives in — nothing is stored or summed in
 * advance. Grouped here in PHP, in Chicago days (no database date functions: MySQL, MariaDB and SQLite alike).
 *
 *  - Money moves by the day it moved: card payments received (bookings and extensions), refunds that went back,
 *    and our commission (ledger, the same as the dashboard).
 *  - Trips by the day they were booked or the day they run (ReportPeriod::$by): every trip that was paid and
 *    confirmed, the cancelled ones counted apart. A trip's value is its total at booking (snapshot), less what was
 *    refunded on it.
 */
final class Reports
{
    /** How many rows a breakdown table shows (the CSV has every boat). */
    public const TOP = 10;

    private const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /** What a report reads of a trip — never the guest's contact details, notes or the price snapshots. */
    private const COLUMNS = [
        'id', 'reference', 'boat_id', 'experience_id', 'promo_code_id', 'status', 'source', 'starts_at', 'hours', 'guests',
        'subtotal_cents', 'discount_cents', 'tax_cents', 'gratuity_cents', 'total_cents', 'amount_paid_cents', 'amount_refunded_cents',
        'heard_from', 'confirmed_at', 'cancelled_at',
    ];

    /**
     * @return array{
     *     money: array{received: int, payments: int, fees: int, refunded: int, net: int, commission: int},
     *     trips: array{booked: int, cancelled: int, kept: int, guests: int, hours: int, value: int, average: int, tax: int, gratuity: int, discount: int, refunded: int},
     *     compare: array{label: string, now: array{received: int, commission: int, booked: int, value: int}, before: array{received: int, commission: int, booked: int, value: int}}|null,
     *     chart: array{unit: string, buckets: list<array{label: string, received: int, trips: int}>, max: int},
     *     boats: list<array{name: string, trips: int, hours: int, guests: int, value: int, commission: int}>,
     *     experiences: list<array{name: string, trips: int, value: int}>,
     *     heard: list<array{name: string, trips: int, value: int}>,
     *     promos: list<array{name: string, trips: int, discount: int, value: int}>,
     *     weekdays: list<array{name: string, trips: int}>,
     *     boats_total: int
     * }
     */
    public function build(ReportPeriod $period): array
    {
        $trips = $this->trips($period)->get();
        $kept = $trips->filter(fn (Booking $booking) => $booking->status !== BookingStatus::Cancelled);
        $commissions = $this->commissionByBooking($this->trips($period));
        $boats = $this->byBoat($kept, $commissions);
        $comparison = $period->comparison();

        return [
            'money' => $this->money($period),
            'trips' => [
                'booked' => $trips->count(),
                'cancelled' => $trips->count() - $kept->count(),
                'kept' => $kept->count(),
                'guests' => (int) $kept->sum('guests'),
                'hours' => (int) $kept->sum('hours'),
                'value' => $value = $this->value($kept),
                'average' => $kept->isEmpty() ? 0 : intdiv($value, $kept->count()),
                'tax' => (int) $kept->sum('tax_cents'),
                'gratuity' => (int) $kept->sum('gratuity_cents'),
                'discount' => (int) $kept->sum('discount_cents'),
                'refunded' => (int) $trips->sum('amount_refunded_cents'),
            ],
            // "vs before", like with like (ReportPeriod::comparison): a running period so far against the same stretch before.
            'compare' => $comparison === null ? null : [
                'label' => $comparison[1]->label(),
                'now' => $this->headline($comparison[0]),
                'before' => $this->headline($comparison[1]),
            ],
            'chart' => $this->chart($period, $trips),
            'boats' => array_slice($boats, 0, self::TOP),
            'boats_total' => count($boats),
            'experiences' => $this->group($kept, fn (Booking $booking) => $booking->experience?->name ?? 'Private charter (no experience)'),
            'heard' => $this->group($kept, fn (Booking $booking) => $booking->heard_from ?: 'Not answered'),
            'promos' => $this->promos($kept),
            'weekdays' => $this->weekdays($kept),
        ];
    }

    /**
     * Every trip of the period that was paid and confirmed (cancelled ones too), oldest first — the CSV download
     * walks it row by row.
     *
     * @return Builder<Booking>
     */
    public function trips(ReportPeriod $period): Builder
    {
        return Booking::query()
            ->select(self::COLUMNS)
            ->whereNotNull('confirmed_at')
            ->whereBetween($period->by === 'trip' ? 'starts_at' : 'confirmed_at', $period->utc())
            ->with(['boat:id,title', 'experience:id,name', 'promoCode:id,code'])
            ->orderBy($period->by === 'trip' ? 'starts_at' : 'confirmed_at')
            ->orderBy('id');
    }

    /**
     * Our commission per trip (booking id => cents, positive), for the trips the query finds.
     *
     * @param  Builder<Booking>  $trips
     * @return Collection<int, int>
     */
    public function commissionByBooking(Builder $trips): Collection
    {
        return LedgerEntry::query()
            ->where('type', LedgerEntryType::Commission)
            ->where('status', '!=', LedgerEntryStatus::Reversed)
            ->whereIn('booking_id', (clone $trips)->setEagerLoads([])->reorder()->select('id'))
            ->get(['booking_id', 'amount_cents'])
            ->groupBy('booking_id')
            ->map(fn (Collection $entries) => -(int) $entries->sum('amount_cents'));
    }

    /**
     * Money per Chicago day of the period (the "Money by day" download).
     *
     * @return list<array{date: string, received: int, refunded: int, commission: int, trips: int}>
     */
    public function daily(ReportPeriod $period): array
    {
        $tz = config('app.display_timezone');
        $day = fn (?CarbonInterface $at) => $at?->toImmutable()->setTimezone($tz)->toDateString();
        $received = $this->payments($period)->get(['amount_cents', 'paid_at'])->groupBy(fn (Payment $p) => $day($p->paid_at))->map->sum('amount_cents');
        $refunded = $this->refunds($period)->get(['amount_cents', 'refunded_at'])->groupBy(fn (Refund $r) => $day($r->refunded_at))->map->sum('amount_cents');
        $commission = $this->commissions($period)->get(['amount_cents', 'created_at'])->groupBy(fn (LedgerEntry $e) => $day($e->created_at))->map(fn ($entries) => -$entries->sum('amount_cents'));
        $column = $period->by === 'trip' ? 'starts_at' : 'confirmed_at';
        $trips = $this->trips($period)->setEagerLoads([])->get([$column])->groupBy(fn (Booking $b) => $day($b->{$column}))->map->count();

        $rows = [];
        for ($date = $period->from->startOfDay(); $date->lessThanOrEqualTo($period->to); $date = $date->addDay()) {
            $key = $date->toDateString();
            $rows[] = ['date' => $key, 'received' => (int) ($received[$key] ?? 0), 'refunded' => (int) ($refunded[$key] ?? 0), 'commission' => (int) ($commission[$key] ?? 0), 'trips' => (int) ($trips[$key] ?? 0)];
        }

        return $rows;
    }

    /**
     * Every boat with a trip in the period (the "By boat" download; the page shows the first TOP).
     *
     * @return list<array{name: string, trips: int, hours: int, guests: int, value: int, commission: int}>
     */
    public function boats(ReportPeriod $period): array
    {
        $kept = $this->trips($period)->get()->filter(fn (Booking $booking) => $booking->status !== BookingStatus::Cancelled);

        return $this->byBoat($kept, $this->commissionByBooking($this->trips($period)));
    }

    /** @return array{received: int, commission: int, booked: int, value: int} the four numbers "vs before" compares */
    private function headline(ReportPeriod $period): array
    {
        $money = $this->money($period);
        $trips = $this->trips($period)->setEagerLoads([])->get();

        return [
            'received' => $money['received'],
            'commission' => $money['commission'],
            'booked' => $trips->count(),
            'value' => $this->value($trips->filter(fn (Booking $booking) => $booking->status !== BookingStatus::Cancelled)),
        ];
    }

    /** @return array{received: int, payments: int, fees: int, refunded: int, net: int, commission: int} */
    private function money(ReportPeriod $period): array
    {
        $payments = $this->payments($period)->get(['amount_cents', 'fee_cents']);
        $refunded = (int) $this->refunds($period)->sum('amount_cents');
        $received = (int) $payments->sum('amount_cents');

        return [
            'received' => $received,
            'payments' => $payments->count(),
            'fees' => (int) $payments->sum('fee_cents'),
            'refunded' => $refunded,
            'net' => $received - $refunded,
            'commission' => -(int) $this->commissions($period)->sum('amount_cents'),
        ];
    }

    /** @return Builder<Payment> succeeded card payments, by the day they were paid */
    private function payments(ReportPeriod $period): Builder
    {
        return Payment::query()->where('status', PaymentIntentStatus::Succeeded)->whereBetween('paid_at', $period->utc());
    }

    /** @return Builder<Refund> money that went back to a card, by the day it went */
    private function refunds(ReportPeriod $period): Builder
    {
        return Refund::query()->where('status', RefundStatus::Succeeded)->whereBetween('refunded_at', $period->utc());
    }

    /** @return Builder<LedgerEntry> our commission entries (−), as the dashboard counts them */
    private function commissions(ReportPeriod $period): Builder
    {
        return LedgerEntry::query()->where('type', LedgerEntryType::Commission)->where('status', '!=', LedgerEntryStatus::Reversed)->whereBetween('created_at', $period->utc());
    }

    /** @param  Collection<int, Booking>  $trips */
    private function value(Collection $trips): int
    {
        return (int) $trips->sum(fn (Booking $booking) => $booking->total_cents - $booking->amount_refunded_cents);
    }

    /**
     * Money received and trips per day, week or month — whichever keeps the chart readable.
     *
     * @param  Collection<int, Booking>  $trips
     * @return array{unit: string, buckets: list<array{label: string, received: int, trips: int}>, max: int}
     */
    private function chart(ReportPeriod $period, Collection $trips): array
    {
        $tz = config('app.display_timezone');
        $days = $period->days();
        $unit = $days <= 45 ? 'day' : ($days <= 190 ? 'week' : 'month');
        $start = fn (CarbonImmutable $at) => match ($unit) {
            'day' => $at->startOfDay(),
            'week' => $at->startOfWeek(CarbonInterface::MONDAY),
            default => $at->startOfMonth(),
        };
        $key = fn (?CarbonInterface $at) => $at === null ? null : $start($at->toImmutable()->setTimezone($tz))->toDateString();

        $received = $this->payments($period)->get(['amount_cents', 'paid_at'])->groupBy(fn (Payment $p) => $key($p->paid_at))->map->sum('amount_cents');
        $column = $period->by === 'trip' ? 'starts_at' : 'confirmed_at';
        $counts = $trips->groupBy(fn (Booking $b) => $key($b->{$column}))->map->count();

        $buckets = [];
        for ($at = $start($period->from); $at->lessThanOrEqualTo($period->to); $at = match ($unit) {
            'day' => $at->addDay(), 'week' => $at->addWeek(), default => $at->addMonthNoOverflow(),
        }) {
            $id = $at->toDateString();
            $buckets[] = [
                'label' => match ($unit) {
                    'day' => $at->format('D, M j'),
                    'week' => 'Week of '.$at->format('M j'),
                    default => $at->format('F Y'),
                },
                'received' => (int) ($received[$id] ?? 0),
                'trips' => (int) ($counts[$id] ?? 0),
            ];
        }

        return ['unit' => $unit, 'buckets' => $buckets, 'max' => max([0, ...array_column($buckets, 'received')])];
    }

    /**
     * @param  Collection<int, Booking>  $kept
     * @param  Collection<int, int>  $commissions
     * @return list<array{name: string, trips: int, hours: int, guests: int, value: int, commission: int}>
     */
    private function byBoat(Collection $kept, Collection $commissions): array
    {
        return $kept->groupBy('boat_id')->map(fn (Collection $trips) => [
            'name' => (string) ($trips->first()->boat?->title ?? 'A deleted boat'),
            'trips' => $trips->count(),
            'hours' => (int) $trips->sum('hours'),
            'guests' => (int) $trips->sum('guests'),
            'value' => $this->value($trips),
            'commission' => (int) $trips->sum(fn (Booking $booking) => $commissions[$booking->id] ?? 0),
        ])->sortByDesc('value')->values()->all();
    }

    /**
     * @param  Collection<int, Booking>  $kept
     * @param  callable(Booking): string  $name
     * @return list<array{name: string, trips: int, value: int}>
     */
    private function group(Collection $kept, callable $name): array
    {
        return $kept->groupBy($name)->map(fn (Collection $trips, int|string $label) => [
            'name' => (string) $label,
            'trips' => $trips->count(),
            'value' => $this->value($trips),
        ])->sortByDesc('trips')->values()->take(self::TOP)->all();
    }

    /**
     * @param  Collection<int, Booking>  $kept
     * @return list<array{name: string, trips: int, discount: int, value: int}>
     */
    private function promos(Collection $kept): array
    {
        return $kept->filter(fn (Booking $booking) => $booking->promoCode !== null)->groupBy(fn (Booking $booking) => $booking->promoCode->code)
            ->map(fn (Collection $trips, string $code) => ['name' => $code, 'trips' => $trips->count(), 'discount' => (int) $trips->sum('discount_cents'), 'value' => $this->value($trips)])
            ->sortByDesc('trips')->values()->take(self::TOP)->all();
    }

    /**
     * Trips by the weekday they run (Chicago), Monday first.
     *
     * @param  Collection<int, Booking>  $kept
     * @return list<array{name: string, trips: int}>
     */
    private function weekdays(Collection $kept): array
    {
        $tz = config('app.display_timezone');
        $counts = $kept->groupBy(fn (Booking $booking) => $booking->starts_at->setTimezone($tz)->dayOfWeekIso)->map->count();

        return array_map(fn (string $name, int $i) => ['name' => $name, 'trips' => (int) ($counts[$i + 1] ?? 0)], self::WEEKDAYS, array_keys(self::WEEKDAYS));
    }
}
