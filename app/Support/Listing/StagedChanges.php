<?php

namespace App\Support\Listing;

use App\Models\Boat;
use App\Models\Harbor;
use App\Models\Media;
use App\Services\ListingWizard;
use App\Support\Money;
use Illuminate\Support\Facades\Crypt;

/**
 * A live boat's edits waiting for the team (PLAN 6.6, ListingWizard::stage), as the admin reviews them: for each
 * step, the fields that change — what guests see now and what the owner asks for.
 */
final class StagedChanges
{
    /** @return list<array{step: string, label: string, rows: list<array{0: string, 1: string, 2: string}>, file?: ?Media, photos?: array{added: list<Media>, removed: list<Media>, cover: ?Media}}> */
    public static function for(Boat $boat): array
    {
        $boat->loadMissing(['harbor', 'insurance.certificate']);
        $staged = $boat->pending_changes ?? [];
        $money = fn ($cents) => $cents === null || $cents === '' ? '—' : Money::format((int) $cents, 'never');
        $prices = fn (?array $map) => $map ? collect($map)->map(fn ($cents, $hours) => "{$hours} h ".Money::format((int) $cents, 'never'))->implode(', ') : '—';
        $markup = fn ($bp) => (int) $bp ? '+'.Money::percent((int) $bp) : 'None';
        $insurance = $boat->insurance;
        $changes = [];

        foreach ($staged as $step => $args) {
            if ($step === 'photos') {
                $changes[] = self::photos($boat, $args);

                continue;
            }
            $rows = match ($step) {
                'insuranceType' => [['Insurance type', (string) $insurance?->insurance_type, $args[0]]],
                'location' => [
                    ['Location type', (string) $boat->location_type, (string) $args[0]['type']],
                    ['Harbor or marina', (string) ($boat->harbor?->name ?? $boat->marina_name), (string) ($args[0]['harbor'] && $args[0]['harbor'] !== 'other' ? Harbor::query()->where('slug', $args[0]['harbor'])->value('name') : $args[0]['marina'])],
                    ['Slip / dock', trim($boat->slip_number.' '.$boat->dock_pier), trim(($args[0]['slip'] ?? '').' '.($args[0]['dock'] ?? ''))],
                    ['Address', collect([$boat->street, $boat->city, $boat->zip])->filter()->implode(', '), collect([$args[0]['street'] ?? null, $args[0]['city'] ?? null, $args[0]['zip'] ?? null])->filter()->implode(', ')],
                ],
                'specs' => [
                    ['Boat', trim($boat->year.' '.$boat->make.' '.$boat->model), trim($args[0]['year'].' '.$args[0]['make'].' '.$args[0]['model'])],
                    ['Type / category', trim(($boat->type?->value ?? '').' · '.$boat->category, ' ·'), $args[0]['type'].' · '.$args[0]['category']],
                    ['Length', $boat->length_ft.' ft', $args[0]['length'].' ft'],
                    ['Passengers', (string) $boat->max_guests, (string) $args[0]['passengers']],
                    ['Registration / HIN', (string) $boat->registration_no, (string) $args[0]['registration']],
                ],
                'operators' => [
                    ['Captain', $boat->captain_source?->value === 'owner' ? "Owner's captain" : 'Our network', $args[0] === 'owner' ? "Owner's captain" : 'Our network'],
                    ['Fishing charter', $boat->fishing_charter ? 'Yes' : 'No', $args[1] ? 'Yes' : 'No'],
                    ['Trip lengths', implode(', ', $boat->durations ?? []).' h', implode(', ', $args[2]).' h'],
                    ['Fuel', (string) $boat->fuel_policy, (string) $args[3]],
                ],
                'pricing' => [
                    ['Hourly rate', $money($boat->hourly_rate_cents), $money($args[0])],
                    ['Minimum', $boat->min_hours.' h', $args[1].' h'],
                    ['Weekend markup', $markup(max(0, (int) $boat->weekend_multiplier_bp - 10000)), $markup($args[2])],
                    ['Fuel & cleaning', $money($boat->cleaning_fee_cents), $money($args[3])],
                    ['Fixed prices', $prices($boat->duration_prices), $prices((array) $args[4])],
                ],
                'packagePricing' => [
                    ['Pricing', ucfirst((string) ($boat->pricing_mode ?? 'custom')), ucfirst((string) $args[0])],
                    ['Trip lengths', implode(', ', $boat->durations ?? []).' h', implode(', ', $args[1]).' h'],
                    ['Minimum', $boat->min_hours.' h', $args[2].' h'],
                    ['Hourly rate', $money($boat->hourly_rate_cents), $money($args[3])],
                    ['Weekend markup', $markup(max(0, (int) $boat->weekend_multiplier_bp - 10000)), $markup($args[4])],
                    ['Fuel & cleaning', $money($boat->cleaning_fee_cents), $money($args[5])],
                    ['Package prices', $prices($boat->duration_prices), $prices((array) $args[6])],
                    ['Captain prices', $prices($boat->captain_prices), $prices((array) $args[7])],
                ],
                'insuranceOwner' => [['Owner answers', 'Current answers', ($args[0]['years'] ?? '—').' years renting, '.count(array_filter($args[0], fn ($v) => $v === 'yes')).' "yes" answers']],
                'insuranceBoat' => [['Boat value', $money($insurance?->boat_value_cents), $money($args[0])]],
                'policy' => [
                    ['Carrier', (string) $insurance?->carrier, (string) $args[0]],
                    ['Policy number', (string) $insurance?->policy_number, Crypt::decryptString($args[1])],
                    ['Expires', (string) $insurance?->expires_on?->toDateString(), (string) $args[2]],
                    ['Liability', (string) $insurance?->liability_limit, (string) $args[3]],
                ],
                'certificate' => [['Certificate', (string) $insurance?->certificate?->original_name, (string) Media::query()->whereKey($args[0])->value('original_name')]],
                default => [],
            };
            $changes[] = [
                'step' => $step,
                'label' => self::LABELS[$step] ?? $step,
                'rows' => array_values(array_filter($rows, fn (array $row) => $row[1] !== $row[2])),
                'file' => $step === 'certificate' ? Media::query()->find($args[0]) : null,
            ];
        }

        return $changes;
    }

    /**
     * The photo changes (D25), with the photos themselves for the admin to look at.
     *
     * @param  array{add?: list<string>, remove?: list<string>, cover?: ?string}  $staged
     * @return array{step: string, label: string, rows: list<array{0: string, 1: string, 2: string}>, file: null, photos: array{added: list<Media>, removed: list<Media>, cover: ?Media}}
     */
    private static function photos(Boat $boat, array $staged): array
    {
        $boat->loadMissing(['photos', 'pendingPhotos']);
        $all = $boat->photos->concat($boat->pendingPhotos)->keyBy('uuid');
        $pick = fn (array $uuids) => array_values(array_filter(array_map(fn ($uuid) => $all->get($uuid), $uuids)));
        $added = $pick((array) ($staged['add'] ?? []));
        $removed = $pick((array) ($staged['remove'] ?? []));
        $cover = isset($staged['cover']) ? $all->get($staged['cover']) : null;
        $after = count(ListingWizard::photosAfterReview($boat));

        return [
            'step' => 'photos',
            'label' => 'Photos',
            'rows' => array_values(array_filter([
                ['Photos', $boat->photos->count().' on the site', $after.' after review'],
                $added !== [] ? ['New photos', '—', (string) count($added)] : null,
                $removed !== [] ? ['Removed', '—', (string) count($removed)] : null,
                $cover !== null ? ['Cover photo', 'Current cover', 'A new cover'] : null,
            ])),
            'file' => null,
            'photos' => ['added' => $added, 'removed' => $removed, 'cover' => $cover],
        ];
    }

    private const LABELS = [
        'insuranceType' => 'Insurance type', 'location' => 'Location', 'specs' => 'Specifications', 'operators' => 'Captain, lengths and fuel',
        'pricing' => 'Price', 'packagePricing' => 'Durations & pricing', 'insuranceOwner' => "Owner's insurance answers",
        'insuranceBoat' => "Boat's insurance answers", 'policy' => 'Insurance policy', 'certificate' => 'Certificate of insurance',
    ];
}
