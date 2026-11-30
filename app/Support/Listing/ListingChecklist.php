<?php

namespace App\Support\Listing;

use App\Enums\CaptainSource;
use App\Models\Boat;
use App\Services\ListingWizard;
use App\Support\Money;

/**
 * Is the listing complete? (PLAN 6.3 / 6.4) Checked from the database, step by step, when the owner submits — the
 * browser's own checks don't count — and shown to the admin on the review page. Each item names the wizard step
 * that fixes it.
 */
final class ListingChecklist
{
    /** @return list<array{step: string, label: string, ok: bool, detail: string}> */
    public static function for(Boat $boat): array
    {
        $boat->loadMissing(['insurance.certificate', 'harbor', 'cancellationPolicy', 'photos', 'availabilityRules', 'owner']);
        $insurance = $boat->insurance;
        $type = $insurance?->insurance_type;
        $recreational = $type === 'recreational';
        $minPhotos = (int) config('listing.rules_engine.min_photos');
        $durations = array_map('intval', $boat->durations ?? []);
        $openDays = $boat->availabilityRules->filter(fn ($rule) => $rule->is_open && $rule->start_times !== [])->count();
        $pricing = config('listing.pricing');
        $ownerAnswers = $insurance?->owner_answers ?? [];
        $boatAnswers = $insurance?->boat_answers ?? [];

        $items = [
            ['insuranceType', 'Insurance type', in_array($type, ['recreational', 'commercial'], true), match ($type) {
                'recreational' => 'Recreational boat insurance',
                'commercial' => 'Commercial charter insurance',
                default => 'Not chosen',
            }],
            ['location', 'Where the boat is kept', self::locationOk($boat), self::locationLabel($boat)],
            ['title', 'Title and description', filled($boat->title) && filled($boat->description), filled($boat->description) ? (string) $boat->title : 'Missing'],
            ['cancellation', 'Cancellation policy', $boat->cancellationPolicy !== null, $boat->cancellationPolicy?->name ?? 'Not chosen'],
            ['photos', "At least {$minPhotos} photos", $boat->photos->count() >= $minPhotos, $boat->photos->count().' added'],
            ['specs', 'Specifications', filled($boat->year) && filled($boat->make) && filled($boat->model) && $boat->type !== null && (int) $boat->length_ft > 0 && filled($boat->category) && (int) $boat->max_guests > 0,
                $boat->length_ft ? "{$boat->length_ft} ft · ".($boat->max_guests ?? '—').' guests' : 'Missing'],
            ['availability', 'Start times', $openDays > 0, $openDays.' '.($openDays === 1 ? 'day' : 'days').' a week'],
            ['operators', 'Captain, durations and fuel', $boat->captain_source !== null && $durations !== [] && in_array($boat->fuel_policy, ['renter', 'owner'], true),
                ($boat->captain_source === CaptainSource::Owner ? "Owner's captain" : 'Our captain network').($durations ? ' · '.implode(', ', $durations).' h' : '')],
            ['pricing', 'Price', $boat->hourly_rate_cents !== null && $boat->hourly_rate_cents >= $pricing['hourly_min_cents'] && $boat->hourly_rate_cents <= $pricing['hourly_max_cents'] && in_array((int) $boat->min_hours, $durations, true),
                $boat->hourly_rate_cents ? Money::format($boat->hourly_rate_cents, 'never').' an hour, '.$boat->min_hours.' h minimum' : 'Not set'],
        ];
        if ($recreational) {
            $items[] = ['insuranceOwner', "Owner's insurance answers", count(array_intersect_key($ownerAnswers, array_flip(self::OWNER_QUESTIONS))) === count(self::OWNER_QUESTIONS) && array_key_exists('years', $ownerAnswers),
                array_key_exists('years', $ownerAnswers) ? $ownerAnswers['years'].' years renting' : 'Not answered'];
            $items[] = ['insuranceBoat', "Boat's insurance answers", (int) $insurance?->boat_value_cents > 0 && count(array_intersect_key($boatAnswers, array_flip(self::BOAT_QUESTIONS))) === count(self::BOAT_QUESTIONS),
                $insurance?->boat_value_cents ? 'Value '.Money::format((int) $insurance->boat_value_cents, 'never') : 'Not answered'];
        }
        $expires = $insurance?->expires_on;
        $items[] = ['policy', 'Insurance policy and certificate', filled($insurance?->carrier) && filled($insurance?->policy_number) && $expires !== null && $expires->isFuture()
            && $insurance->certificate !== null && $insurance->certified_at !== null && ($recreational || filled($insurance->liability_limit)),
            $insurance?->carrier ? $insurance->carrier.($expires ? ', until '.$expires->format('M j, Y') : '').($insurance->certificate ? '' : ' · no certificate') : 'Not added'];
        $items[] = ['review', 'Phone number to reach the owner', filled($boat->owner?->phone), $boat->owner?->phone ?? 'Missing'];

        return array_map(fn (array $item) => ['step' => $item[0], 'label' => $item[1], 'ok' => (bool) $item[2], 'detail' => (string) $item[3]], $items);
    }

    /** @return list<array{step: string, label: string, ok: bool, detail: string}> what still stops the listing */
    public static function problems(Boat $boat): array
    {
        return array_values(array_filter(self::for($boat), fn (array $item) => ! $item['ok']));
    }

    /** The yes / no questions about the owner (the Buoy-style answers kept for the insurer, D24). */
    public const OWNER_QUESTIONS = ['claims', 'criminal', 'over_capacity', 'bankruptcy', 'business', 'other_policy'];

    /** The yes / no questions about the boat; `captained` is always yes (every trip is captained, D24). */
    public const BOAT_QUESTIONS = ['customized', 'underlying', 'attachments', 'seaworthy', 'racing', 'special', 'captained'];

    private static function locationOk(Boat $boat): bool
    {
        if (! in_array($boat->location_type, config('listing.location_types'), true)) {
            return false;
        }
        $fields = config('listing.location_fields')[$boat->location_type] ?? [];
        if (in_array('marina', $fields, true) && $boat->harbor_id === null && blank($boat->marina_name)) {
            return false;
        }

        return $boat->harbor_id !== null || (filled($boat->street) && filled($boat->city) && filled($boat->state) && filled($boat->zip));
    }

    private static function locationLabel(Boat $boat): string
    {
        if ($boat->location_type === null) {
            return 'Not added';
        }
        $place = $boat->harbor?->name ?? $boat->marina_name ?? trim(($boat->street ?? '').', '.($boat->city ?? ''), ', ');

        return $boat->location_type.($place !== '' ? ' · '.$place : '');
    }

    /** The step that comes after the one the owner reached (where an unfinished wizard continues). */
    public static function nextStep(Boat $boat): ?string
    {
        $current = (int) array_search($boat->wizard_step ?: 'intro', ListingWizard::STEPS, true);
        foreach (ListingWizard::stepsFor($boat) as $step) {
            if (array_search($step, ListingWizard::STEPS, true) > $current) {
                return $step;
            }
        }

        return null;
    }
}
