<?php

namespace App\Support\Listing;

use App\Models\Boat;

/**
 * "Suggested" prices in Durations & pricing (PLAN 6.5, decision 6: no market data, a rule table we keep): the hourly
 * rate for the boat's length from `config('listing.estimate.hourly_by_length')` (the table the earnings estimate uses
 * too), and a package price per trip length = that rate × hours, in whole dollars. Owners can switch to Custom.
 */
final class SuggestedPricing
{
    public static function hourlyCents(?int $lengthFt): int
    {
        $rows = config('listing.estimate.hourly_by_length');
        $row = collect($rows)->first(fn (array $row) => (int) $lengthFt <= $row['max_ft']) ?? $rows[array_key_last($rows)];

        return (int) $row['hourly_cents'];
    }

    /**
     * @param  list<int>  $durations
     * @return array<int, int> hours → cents
     */
    public static function packages(Boat $boat, array $durations): array
    {
        $hourly = self::hourlyCents($boat->length_ft);
        $prices = [];
        foreach ($durations as $hours) {
            $prices[(int) $hours] = (int) (round($hourly * $hours / 100) * 100);
        }

        return $prices;
    }
}
