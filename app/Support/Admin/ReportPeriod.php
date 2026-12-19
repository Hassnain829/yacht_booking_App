<?php

namespace App\Support\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The period an admin report covers (10.E), in Chicago days: a preset (this month, last month, the last 30 / 90 days,
 * this year, last year) or the admin's own dates. Read from the query string against a whitelist; anything else
 * falls back to this month and says so — a report never fails on a bad address.
 */
final class ReportPeriod
{
    public const PRESETS = [
        'this-month' => 'This month',
        'last-month' => 'Last month',
        'last-30' => 'Last 30 days',
        'last-90' => 'Last 90 days',
        'this-year' => 'This year',
        'last-year' => 'Last year',
        'custom' => 'Choose dates',
    ];

    /** Count a trip by the day it was booked or the day it runs. */
    public const BY = ['booked' => 'Booking date', 'trip' => 'Trip date'];

    /** The longest custom period (two years), and how far back / ahead the dates may go. */
    public const MAX_DAYS = 731;

    public const EARLIEST = '2020-01-01';

    private function __construct(
        public readonly string $preset,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $by,
        public readonly ?string $problem = null,
    ) {}

    public static function fromRequest(Request $request, ?CarbonImmutable $now = null): self
    {
        $value = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $by = array_key_exists($value('by'), self::BY) ? $value('by') : 'booked';
        $preset = array_key_exists($value('period'), self::PRESETS) ? $value('period') : 'this-month';

        return self::make($preset, $value('from'), $value('to'), $by, $now);
    }

    public static function make(string $preset, string $from = '', string $to = '', string $by = 'booked', ?CarbonImmutable $now = null): self
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(config('app.display_timezone'));
        $today = $now->startOfDay();

        if ($preset === 'custom') {
            $start = self::day($from);
            $end = self::day($to);
            $problem = match (true) {
                $start === null || $end === null => 'Choose both dates.',
                $start->greaterThan($end) => 'The first date must be before the last one.',
                $start->lessThan(CarbonImmutable::parse(self::EARLIEST, $now->timezone)) => 'Choose dates from 2020 on.',
                $end->greaterThan($today->addYear()) => 'Choose dates up to a year ahead.',
                (int) $start->diffInDays($end) + 1 > self::MAX_DAYS => 'Choose at most two years.',
                default => null,
            };
            if ($problem === null) {
                return new self('custom', $start, $end->endOfDay(), $by);
            }

            return new self('this-month', $today->startOfMonth(), $today->endOfMonth(), $by, $problem.' Showing this month instead.');
        }

        [$start, $end] = match ($preset) {
            'last-month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            'last-30' => [$today->subDays(29), $today->endOfDay()],
            'last-90' => [$today->subDays(89), $today->endOfDay()],
            'this-year' => [$today->startOfYear(), $today->endOfYear()],
            'last-year' => [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()],
            default => [$today->startOfMonth(), $today->endOfMonth()],
        };

        return new self(array_key_exists($preset, self::PRESETS) ? $preset : 'this-month', $start, $end, array_key_exists($by, self::BY) ? $by : 'booked');
    }

    /**
     * What "vs before" compares, like with like: [this period so far, the same stretch before it]. A period still
     * running is cut at today — this month so far against the same days of last month, this year so far against the
     * same part of last year —, a month or a year against the one before, other periods against the same number of
     * days just before. Null when the period hasn't started yet.
     *
     * @return array{0: self, 1: self}|null
     */
    public function comparison(?CarbonImmutable $now = null): ?array
    {
        $today = ($now ?? CarbonImmutable::now())->setTimezone($this->from->timezone)->endOfDay();
        if ($this->from->greaterThan($today)) {
            return null;
        }
        $running = $this->isRunning($now);
        $end = $running ? $today : $this->to;
        $monthBefore = $this->from->subMonthNoOverflow();
        [$from, $to] = match ($this->preset) {
            // A whole month against the whole month before; this month so far against the same days of last month.
            'this-month', 'last-month' => [$monthBefore, $running ? $end->subMonthNoOverflow()->min($monthBefore->endOfMonth()) : $monthBefore->endOfMonth()],
            'this-year', 'last-year' => [$this->from->subYear(), $end->subYearNoOverflow()],
            default => [$this->from->subDays((int) $this->from->diffInDays($end->startOfDay()) + 1), $this->from->subSecond()],
        };

        return [new self($this->preset, $this->from, $end, $this->by), new self('custom', $from, $to, $this->by)];
    }

    /** The period goes on past today (this month, this year, dates ahead): its numbers are "so far". */
    public function isRunning(?CarbonImmutable $now = null): bool
    {
        return $this->to->greaterThan(($now ?? CarbonImmutable::now())->setTimezone($this->from->timezone)->endOfDay());
    }

    public function days(): int
    {
        return (int) $this->from->startOfDay()->diffInDays($this->to->startOfDay()) + 1;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the period in UTC, for queries */
    public function utc(): array
    {
        return [$this->from->utc(), $this->to->utc()];
    }

    public function label(): string
    {
        return $this->from->isSameDay($this->to) ? $this->from->format('M j, Y')
            : ($this->from->year === $this->to->year ? $this->from->format('M j').' – '.$this->to->format('M j, Y') : $this->from->format('M j, Y').' – '.$this->to->format('M j, Y'));
    }

    /** @return array<string, string> the query string that shows this period again (links, the CSV downloads) */
    public function query(): array
    {
        return array_filter([
            'period' => $this->preset,
            'from' => $this->preset === 'custom' ? $this->from->toDateString() : null,
            'to' => $this->preset === 'custom' ? $this->to->toDateString() : null,
            'by' => $this->by,
        ]);
    }

    /** "2026-12-05" → that Chicago day (start of day); anything else → null. */
    public static function day(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, config('app.display_timezone'));

        return $date !== false && $date->toDateString() === $value ? $date : null;
    }
}
