<?php

namespace App\Support\Listing;

use App\Enums\AmenityGroup;
use App\Enums\CaptainSource;
use App\Models\Amenity;
use App\Models\Boat;
use App\Models\Media;
use App\Services\ListingWizard;
use App\Support\Money;
use App\Support\StartTimes;
use Illuminate\Support\Facades\Crypt;

/**
 * An owner's listing in the shape the wizard uses (resources/js/pages/list-boat.js, PLAN 6.2 / 6.3). Every value comes
 * from the database; the browser only edits a copy and sends each step back. A step not answered yet sends null, so
 * the wizard offers its own defaults instead of the database's column defaults (e.g. no "multiple bookings: no"
 * pre-ticked): start times exist, a notice is set, lengths are chosen, a price is set.
 */
final class ListingState
{
    /** @return array<string, mixed> */
    public static function for(Boat $boat): array
    {
        $boat->loadMissing(['harbor', 'cancellationPolicy', 'amenities', 'photos', 'insurance.certificate', 'availabilityRules']);
        $insurance = $boat->insurance;
        $makes = config('listing.makes');
        $knownMake = $boat->make !== null && in_array($boat->make, $makes, true);
        $rulesSaved = is_array($boat->rules) && array_key_exists('not_allowed', $boat->rules);
        $amenities = fn (AmenityGroup $group) => $boat->amenities->where('group', $group)->map(fn (Amenity $a) => $a->ulid)->values()->all();

        $state = [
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
            'photos' => array_map(fn (array $photo) => ['id' => $photo['media']->uuid, 'url' => $photo['media']->url('card'), 'pending' => $photo['pending']], ListingWizard::photosAfterReview($boat)), // D25: as they will be after review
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
            'availability' => $boat->availabilityRules->isNotEmpty() ? self::availability($boat) : null,
            'advance_notice' => ListingOptions::keyFor('advance_notice', $boat->advance_notice_minutes), // 0 (the column default) is no option
            'multi_booking' => $boat->allow_multiple_bookings || ListingWizard::passed($boat, 'multi') ? [
                'allow' => $boat->allow_multiple_bookings ? 'yes' : 'no',
                'buffer' => ListingOptions::keyFor('buffers', $boat->buffer_minutes) ?? '1h',
            ] : null,
            'operators' => $boat->durations !== null ? [
                'renter' => false, // every trip is captained (D24)
                'captain' => true,
                'captain_network' => $boat->captain_source === CaptainSource::Owner ? 'no' : 'yes',
                'fishing_charter' => $boat->fishing_charter ? 'yes' : 'no',
            ] : null,
            'durations' => $boat->durations !== null ? array_map('intval', $boat->durations) : null,
            'fuel' => $boat->fuel_policy,
            'pricing' => $boat->hourly_rate_cents !== null ? [
                'hourly' => Money::input($boat->hourly_rate_cents),
                'min_hours' => (int) $boat->min_hours,
                'weekend_markup_bp' => max(0, (int) ($boat->weekend_multiplier_bp ?? 10000) - 10000),
                'cleaning_fee' => $boat->cleaning_fee_cents ? Money::input($boat->cleaning_fee_cents) : '',
                'fixed' => (object) array_map(fn ($cents) => Money::input((int) $cents), $boat->duration_prices ?? []), // an object: hours → price (a JsonResource would turn a numeric-keyed array into a list)
            ] : null,
            'insurance_owner' => $insurance?->owner_answers ? array_map(fn ($v) => $v === null ? '' : (string) $v, $insurance->owner_answers) : null,
            'insurance_boat' => $insurance?->boat_answers ? ['value' => $insurance->boat_value_cents ? (string) intdiv((int) $insurance->boat_value_cents, 100) : ''] + $insurance->boat_answers : null,
            'policy' => [
                'carrier' => $insurance?->carrier ?? '',
                'policy' => $insurance?->policy_number ?? '',
                'expires' => $insurance?->expires_on?->toDateString() ?? '',
                'liability' => $insurance?->liability_limit ?? '',
                'certify' => $insurance?->certified_at !== null,
                'coi' => $insurance?->certificate?->original_name ?? '',
                'coi_url' => $insurance?->certificate ? route('files.show', $insurance->certificate) : '',
            ],
        ];

        return $boat->pending_changes ? self::withStaged($state, $boat) : $state;
    }

    /**
     * A live boat's edits waiting for the team (ListingWizard::stage, 6.6) shown instead of the live values, so the
     * owner keeps editing what they sent.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private static function withStaged(array $state, Boat $boat): array
    {
        $staged = $boat->pending_changes;
        $text = fn ($value) => $value === null ? '' : (string) $value;
        if (isset($staged['insuranceType'])) {
            $state['insurance_type'] = $staged['insuranceType'][0];
        }
        if (isset($staged['location'])) {
            $state['location'] = array_merge($state['location'], array_map($text, array_intersect_key($staged['location'][0], array_flip(['type', 'harbor', 'marina', 'slip', 'dock', 'street', 'city', 'state', 'zip']))));
        }
        if (isset($staged['specs'])) {
            $specs = $staged['specs'][0];
            $known = in_array($specs['make'], config('listing.makes'), true);
            $state['specs'] = array_map($text, ['registration' => $specs['registration'], 'year' => $specs['year'], 'make' => $known ? $specs['make'] : 'Other', 'make_other' => $known ? '' : $specs['make'],
                'model' => $specs['model'], 'type' => $specs['type'], 'length' => $specs['length'], 'category' => $specs['category'], 'engines' => $specs['engines'], 'horsepower' => $specs['horsepower'],
                'engine_year' => $specs['engine_year'], 'engine_type' => $specs['engine_type'], 'staterooms' => $specs['staterooms'], 'sleeps' => $specs['sleeps'], 'beds' => $specs['beds'], 'passengers' => $specs['passengers']]);
        }
        if (isset($staged['operators'])) {
            [$captain, $fishing, $durations, $fuel] = $staged['operators'];
            $state['operators'] = ['renter' => false, 'captain' => true, 'captain_network' => $captain === 'owner' ? 'no' : 'yes', 'fishing_charter' => $fishing ? 'yes' : 'no'];
            $state['durations'] = array_map('intval', $durations);
            $state['fuel'] = $fuel;
        }
        if (isset($staged['pricing'])) {
            [$hourly, $min, $markup, $cleaning, $fixed] = $staged['pricing'];
            $state['pricing'] = ['hourly' => Money::input($hourly), 'min_hours' => $min, 'weekend_markup_bp' => $markup, 'cleaning_fee' => $cleaning ? Money::input($cleaning) : '',
                'fixed' => (object) array_map(fn ($cents) => Money::input((int) $cents), (array) $fixed)];
        }
        if (isset($staged['insuranceOwner'])) {
            $state['insurance_owner'] = array_map($text, $staged['insuranceOwner'][0]);
        }
        if (isset($staged['insuranceBoat'])) {
            $state['insurance_boat'] = ['value' => (string) intdiv((int) $staged['insuranceBoat'][0], 100)] + $staged['insuranceBoat'][1];
        }
        if (isset($staged['policy'])) {
            [$carrier, $number, $expires, $liability, $certified] = $staged['policy'];
            $state['policy'] = array_merge($state['policy'], ['carrier' => $carrier, 'policy' => Crypt::decryptString($number), 'expires' => $expires, 'liability' => $liability ?? '', 'certify' => (bool) $certified]);
        }
        if (isset($staged['certificate']) && ($media = Media::query()->find($staged['certificate'][0])) !== null) {
            $state['policy']['coi'] = $media->original_name;
            $state['policy']['coi_url'] = route('files.show', $media);
        }
        $state['pending'] = array_values(array_intersect([...ListingWizard::GATED, 'photos'], array_keys($staged)));

        return $state;
    }

    /** @return array{mode: string, days: array<string, array{on: bool, start: string, end: string}>} */
    public static function availability(Boat $boat): array
    {
        $rules = $boat->availabilityRules->keyBy('weekday');
        $days = [];
        $default = true;
        foreach (ListingOptions::WEEKDAYS as $key => $weekday) {
            $rule = $rules->get($weekday);
            $times = StartTimes::normalize($rule?->start_times ?? []);
            $on = (bool) $rule?->is_open && $times !== [];
            $days[$key] = ['on' => $on, 'start' => $on ? $times[0] : StartTimes::DEFAULT_FIRST, 'end' => $on ? $times[count($times) - 1] : StartTimes::DEFAULT_LAST];
            $default = $default && $on && $times === StartTimes::defaults();
        }

        return ['mode' => $default ? 'default' : 'custom', 'days' => $days];
    }

    private static function text(?int $value): string
    {
        return $value === null ? '' : (string) $value;
    }
}
