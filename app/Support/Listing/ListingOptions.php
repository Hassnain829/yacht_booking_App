<?php

namespace App\Support\Listing;

/**
 * The wizard's short option keys (PLAN 6.3) ↔ what the boat stores: "30m" / "6h" / "3d" ↔ minutes
 * (config/listing.php `advance_notice`, `buffers`), "Mon"… ↔ weekday numbers (0 = Sunday, like Carbon).
 */
final class ListingOptions
{
    /** The wizard's day keys → the weekday numbers of boat_availability_rules (0 = Sunday). */
    public const WEEKDAYS = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 0];

    /** @return list<string> the keys of one option list, e.g. ['1h', '3h', …] */
    public static function keys(string $list): array
    {
        return array_map(fn (array $option) => (string) $option[0], config('listing.'.$list, []));
    }

    /** "30m" → 30, "6h" → 360, "3d" → 4320. */
    public static function minutes(string $key): int
    {
        if (preg_match('/^(\d{1,3})([mhd])$/', $key, $m) !== 1) {
            return 0;
        }

        return (int) $m[1] * ['m' => 1, 'h' => 60, 'd' => 1440][$m[2]];
    }

    /** The key of a list whose minutes match, e.g. 360 → "6h"; null when none does. */
    public static function keyFor(string $list, ?int $minutes): ?string
    {
        foreach (self::keys($list) as $key) {
            if (self::minutes($key) === $minutes) {
                return $key;
            }
        }

        return null;
    }

    /** The label of a key ("6h" → "6 hours"). */
    public static function label(string $list, ?string $key): ?string
    {
        foreach (config('listing.'.$list, []) as $option) {
            if ((string) $option[0] === $key) {
                return (string) $option[1];
            }
        }

        return null;
    }
}
