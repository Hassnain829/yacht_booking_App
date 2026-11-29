<?php

namespace App\Support\Listing;

use App\Enums\AmenityGroup;
use App\Models\Amenity;
use App\Models\Boat;
use App\Models\Media;

/**
 * An owner's listing in the shape the wizard uses (resources/js/pages/list-boat.js, PLAN 6.2): what the boat
 * details steps show. Every value comes from the database; the browser only edits a copy and sends each step back.
 */
final class ListingState
{
    /** @return array<string, mixed> */
    public static function for(Boat $boat): array
    {
        $boat->loadMissing(['harbor', 'cancellationPolicy', 'amenities', 'photos', 'insurance']);
        $makes = config('listing.makes');
        $knownMake = $boat->make !== null && in_array($boat->make, $makes, true);
        $rulesSaved = is_array($boat->rules) && array_key_exists('not_allowed', $boat->rules);
        $amenities = fn (AmenityGroup $group) => $boat->amenities->where('group', $group)->map(fn (Amenity $a) => $a->ulid)->values()->all();

        return [
            'id' => $boat->ulid,
            'status' => $boat->status->value,
            'step' => $boat->wizard_step ?: 'intro',
            'insurance_type' => $boat->insurance?->insurance_type ?? '',
            'location' => [
                'type' => $boat->location_type ?? '',
                'harbor' => $boat->harbor?->slug ?? ($boat->location_type !== null ? 'other' : ''),
                'marina' => $boat->harbor ? '' : ($boat->marina_name ?? ''),
                'slip' => $boat->slip_number ?? '',
                'dock' => $boat->dock_pier ?? '',
                'country' => 'United States',
                'street' => $boat->street ?? '',
                'city' => $boat->city ?? 'Chicago',
                'state' => $boat->state ?? 'IL',
                'zip' => $boat->zip ?? '',
            ],
            'title' => $boat->title ?? '',
            'description' => $boat->description ?? '',
            'cancellation' => $boat->cancellationPolicy?->slug ?? 'flexible',
            'rules' => $rulesSaved ? array_values(array_diff(config('listing.rules'), $boat->rules['not_allowed'])) : [], // a new draft allows nothing until the owner says so (mockup)
            'features' => $amenities(AmenityGroup::Feature),
            'extras' => $amenities(AmenityGroup::Extra),
            'navigation' => $amenities(AmenityGroup::Navigation),
            'photos' => $boat->photos->map(fn (Media $photo) => ['id' => $photo->uuid, 'url' => $photo->url('card')])->values()->all(),
            'specs' => [
                'registration' => $boat->registration_no ?? '',
                'year' => $boat->year ? (string) $boat->year : '',
                'make' => $boat->make === null ? '' : ($knownMake ? $boat->make : 'Other'),
                'make_other' => $boat->make !== null && ! $knownMake ? $boat->make : '',
                'model' => $boat->model ?? '',
                'type' => $boat->type?->value ?? '',
                'length' => $boat->length_ft ? (string) $boat->length_ft : '',
                'category' => $boat->category ?? '',
                'engines' => self::text($boat->engine_count),
                'horsepower' => self::text($boat->horsepower),
                'engine_year' => self::text($boat->engine_year),
                'engine_type' => $boat->engine_type ?? '',
                'staterooms' => self::text($boat->staterooms),
                'sleeps' => self::text($boat->sleeps),
                'beds' => self::text($boat->beds),
                'passengers' => self::text($boat->max_guests),
            ],
        ];
    }

    private static function text(?int $value): string
    {
        return $value === null ? '' : (string) $value;
    }
}
