<?php

namespace App\Enums;

/** What a guest's problem report is about (booking_complaints.category, PLAN §6.5 / §7.6). */
enum ComplaintCategory: string
{
    case BoatCondition = 'boat_condition';
    case Cleanliness = 'cleanliness';
    case LateStart = 'late_start';
    case Safety = 'safety';
    case MissingAmenities = 'missing_amenities';
    case Captain = 'captain';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::BoatCondition => 'Boat condition',
            self::Cleanliness => 'Cleanliness',
            self::LateStart => 'Late start',
            self::Safety => 'Safety',
            self::MissingAmenities => 'Missing amenities',
            self::Captain => 'Captain',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> value => label, for the report form */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $case) => $case->label(), self::cases()));
    }
}
