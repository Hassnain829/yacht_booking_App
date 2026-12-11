<?php

namespace App\Enums;

/** How an add-on is priced: once per booking, per guest, or per hour of the trip (owner add-ons, 6.5). */
enum AddonUnit: string
{
    case Flat = 'flat';
    case PerGuest = 'per_guest';
    case PerHour = 'per_hour';

    public function label(): string
    {
        return match ($this) {
            self::Flat => 'per booking',
            self::PerGuest => 'per guest',
            self::PerHour => 'per hour',
        };
    }
}
