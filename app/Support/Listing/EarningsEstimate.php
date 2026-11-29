<?php

namespace App\Support\Listing;

use Carbon\CarbonImmutable;

/**
 * The rough monthly earnings an owner might expect (PLAN 6.1, decision 6: rule-based, no market data) — shown on
 * the start page and in the wizard header. resources/js/lib/owner-estimate.js `estimateMonthlyCents()` gives the
 * same number in the browser; both read `config('listing.estimate')`.
 *
 *   hourly  = the typical guest price per hour for the boat's length (the table)
 *   monthly = hourly × the booked hours per month × (1 − commission), +10% for a boat built in the last 10 years
 */
final class EarningsEstimate
{
    public static function monthlyCents(?int $lengthFt, ?int $year, int $commissionBp, ?CarbonImmutable $now = null): ?int
    {
        if ($lengthFt === null || $lengthFt < 1) {
            return null;
        }
        $table = config('listing.estimate');
        $hourly = collect($table['hourly_by_length'])->first(fn (array $row) => $lengthFt <= $row['max_ft'])['hourly_cents']
            ?? last($table['hourly_by_length'])['hourly_cents'];
        $gross = $hourly * $table['booked_hours_per_month'];
        $now ??= CarbonImmutable::now();
        if ($year !== null && $year >= $now->year - $table['newer_boat_years']) {
            $gross = (int) round($gross * (10000 + $table['newer_boat_bonus_bp']) / 10000);
        }

        return (int) (round($gross * (10000 - $commissionBp) / 10000 / 100) * 100); // whole dollars
    }
}
