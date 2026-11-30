<?php

namespace App\Services;

use App\Enums\AmenityGroup;
use App\Enums\BoatType;
use App\Models\Amenity;
use App\Models\Boat;
use App\Models\BoatInsurance;
use App\Models\CancellationPolicy;
use App\Models\Harbor;
use App\Models\Media;
use App\Models\User;
use App\Support\Listing\ListingOptions;
use App\Support\StartTimes;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Saves the owner's listing wizard, one step at a time (PLAN 6.2 / 6.3). Every value was validated by the step's
 * FormRequest; nothing here takes the status, the owner or the ownership from a request. The furthest step the owner
 * reached is kept (`wizard_step`): it only moves forward, one step at a time (canReach), so Save and exit / coming
 * back resumes there and steps can't be skipped. The submit (SubmitListing) checks everything again.
 */
class ListingWizard
{
    /** The wizard's steps, in order (the browser's ids). */
    public const STEPS = [
        'intro', 'insuranceType', 'location', 'title', 'cancellation', 'rules', 'features', 'photos', 'specs',
        'availability', 'advance', 'multi', 'operators', 'pricing', 'insurance', 'insuranceOwner', 'insuranceBoat', 'policy', 'review',
    ];

    /** Only for recreational insurance: the Buoy-style questions (D24). Commercial operators skip them. */
    public const RECREATIONAL_STEPS = ['insurance', 'insuranceOwner', 'insuranceBoat'];

    public function __construct(private BoatPhotoService $photos, private MediaService $media, private AuditService $audit) {}

    /** @return list<string> this boat's steps, in order */
    public static function stepsFor(Boat $boat): array
    {
        $commercial = $boat->insurance?->insurance_type === 'commercial';

        return array_values(array_filter(self::STEPS, fn (string $step) => ! ($commercial && in_array($step, self::RECREATIONAL_STEPS, true))));
    }

    /** Has the owner gone past this step (so its answers were saved)? */
    public static function passed(Boat $boat, string $step): bool
    {
        return (int) array_search($step, self::STEPS, true) < (int) array_search($boat->wizard_step ?: 'intro', self::STEPS, true);
    }

    /** May the owner move on to `$step`? A step already reached, or the very next one — never further. */
    public static function canReach(Boat $boat, string $step): bool
    {
        $current = (int) array_search($boat->wizard_step ?: 'intro', self::STEPS, true);
        $target = array_search($step, self::STEPS, true);
        if ($target === false || $target <= $current) {
            return $target !== false;
        }
        foreach (self::stepsFor($boat) as $next) {
            if (array_search($next, self::STEPS, true) > $current) {
                return $next === $step;
            }
        }

        return false;
    }

    /** The owner moved on (checked by the step's FormRequest with canReach); the wizard never moves back. */
    public function reached(Boat $boat, ?string $step): void
    {
        if ($step !== null && self::canReach($boat, $step) && ! self::passed($boat, $step) && $boat->wizard_step !== $step) {
            $boat->forceFill(['wizard_step' => $step])->save();
        }
    }

    public function insuranceType(Boat $boat, string $type): void
    {
        $this->insurance($boat)->forceFill(['insurance_type' => $type])->save();
    }

    /**
     * @param  array{type: string, harbor: ?string, marina: ?string, slip: ?string, dock: ?string, street: ?string, city: ?string, state: ?string, zip: ?string}  $location
     */
    public function location(Boat $boat, array $location): void
    {
        $fields = config('listing.location_fields')[$location['type']] ?? [];
        $harbor = $location['harbor'] && $location['harbor'] !== 'other' && in_array('marina', $fields, true)
            ? Harbor::query()->where('slug', $location['harbor'])->first()
            : null;

        $boat->fill([
            'location_type' => $location['type'],
            'harbor_id' => $harbor?->getKey(),
            'marina_name' => in_array('marina', $fields, true) ? ($harbor?->name ?? $location['marina']) : null,
            'slip_number' => in_array('slip', $fields, true) ? $location['slip'] : null,
            'dock_pier' => in_array('dock', $fields, true) ? $location['dock'] : null,
            'street' => $harbor ? null : $location['street'],
            'city' => $harbor ? 'Chicago' : $location['city'],
            'state' => $harbor ? 'IL' : $location['state'],
            'zip' => $harbor ? null : $location['zip'],
            'country' => 'US',
        ])->save();
    }

    public function title(Boat $boat, string $title, string $description): void
    {
        $boat->fill(['title' => $title, 'description' => $description])->save();
    }

    public function cancellation(Boat $boat, string $slug): void
    {
        $boat->fill(['cancellation_policy_id' => CancellationPolicy::query()->where('slug', $slug)->value('id')])->save();
    }

    /** @param list<string> $allowed  what guests may bring or do; everything else is stored as not allowed */
    public function rules(Boat $boat, array $allowed): void
    {
        $boat->fill(['rules' => ['not_allowed' => array_values(array_diff(config('listing.rules'), $allowed))]])->save();
    }

    /**
     * The boat's features, extras and navigation (the admin's amenity lists). Its other amenity groups (cabin,
     * galley… — set by the admin) are kept.
     *
     * @param  list<string>  $ulids
     */
    public function features(Boat $boat, array $ulids): void
    {
        $groups = [AmenityGroup::Feature->value, AmenityGroup::Extra->value, AmenityGroup::Navigation->value];
        $chosen = Amenity::query()->whereIn('ulid', $ulids)->whereIn('group', $groups)->pluck('id')->all();
        $kept = $boat->amenities()->whereNotIn('group', $groups)->pluck('amenities.id')->all();
        $boat->amenities()->sync([...$kept, ...$chosen]);
        PublicCatalog::flushAfterCommit(); // a pivot sync fires no model events
    }

    /**
     * @param  array{registration: ?string, year: int, make: string, model: string, type: string, length: int, category: string, engines: ?int, horsepower: ?int, engine_year: ?int, engine_type: ?string, staterooms: ?int, sleeps: ?int, beds: ?int, passengers: int}  $specs
     */
    public function specs(Boat $boat, array $specs): void
    {
        $boat->fill([
            'registration_no' => $specs['registration'],
            'year' => $specs['year'],
            'make' => $specs['make'],
            'model' => $specs['model'],
            'type' => BoatType::from($specs['type']),
            'length_ft' => $specs['length'],
            'category' => $specs['category'],
            'engine_count' => $specs['engines'],
            'horsepower' => $specs['horsepower'],
            'engine_year' => $specs['engine_year'],
            'engine_type' => $specs['engine_type'],
            'staterooms' => $specs['staterooms'],
            'sleeps' => $specs['sleeps'],
            'beds' => $specs['beds'],
            'max_guests' => $specs['passengers'],
        ])->save();
    }

    /**
     * Start times per weekday (6.3, Boatsetter-style): "default" = every day 8 AM – 6 PM; "custom" = each day on or
     * off with its first and last start time (every half hour in between, on the StartTimes grid).
     *
     * @param  array<string, array{on: bool, start: string, end: string}>  $days  keyed mon … sun
     */
    public function availability(Boat $boat, string $mode, array $days): void
    {
        DB::transaction(function () use ($boat, $mode, $days): void {
            foreach (ListingOptions::WEEKDAYS as $key => $weekday) {
                $day = $mode === 'default' ? ['on' => true, 'start' => StartTimes::DEFAULT_FIRST, 'end' => StartTimes::DEFAULT_LAST] : $days[$key];
                $times = $day['on'] ? StartTimes::between($day['start'], $day['end']) : [];
                $boat->availabilityRules()->updateOrCreate(['weekday' => $weekday], ['is_open' => $times !== [], 'start_times' => $times]);
            }
        });
        PublicCatalog::flushAfterCommit();
    }

    public function advance(Boat $boat, string $notice): void
    {
        $boat->fill(['advance_notice_minutes' => ListingOptions::minutes($notice)])->save();
    }

    public function multi(Boat $boat, bool $allow, ?string $buffer): void
    {
        $boat->fill(['allow_multiple_bookings' => $allow, 'buffer_minutes' => $allow && $buffer !== null ? ListingOptions::minutes($buffer) : 0])->save();
    }

    /**
     * Who captains the boat (every trip is captained, D24: our network or the owner's own USCG captain), the trip
     * lengths offered and who pays for fuel. A minimum or a fixed price for a length no longer offered goes.
     *
     * @param  list<int>  $durations
     */
    public function operators(Boat $boat, string $captainSource, bool $fishing, array $durations, string $fuel): void
    {
        sort($durations);
        $prices = array_intersect_key($boat->duration_prices ?? [], array_flip(array_map('strval', $durations)));
        $boat->fill([
            'captain_source' => $captainSource,
            'renter_operated_allowed' => false,
            'fishing_charter' => $fishing,
            'durations' => $durations,
            'fuel_policy' => $fuel,
            'min_hours' => in_array((int) $boat->min_hours, $durations, true) ? $boat->min_hours : $durations[0],
            'duration_prices' => $prices === [] ? null : $prices,
        ])->save();
    }

    /**
     * The owner's asking price (6.3). The admin confirms it before the boat goes live (6.4); per-length package
     * prices with suggestions come with Manage a boat (6.5).
     *
     * @param  array<int, int>  $fixedCents  hours → a fixed price for that length (lengths offered, from the minimum up)
     */
    public function pricing(Boat $boat, int $hourlyCents, int $minHours, int $weekendMarkupBp, int $cleaningCents, array $fixedCents): void
    {
        $offered = array_map('intval', $boat->durations ?? []);
        $fixed = [];
        foreach ($fixedCents as $hours => $cents) {
            if (in_array((int) $hours, $offered, true) && $hours >= $minHours) {
                $fixed[(string) $hours] = $cents;
            }
        }
        ksort($fixed);
        $boat->fill([
            'hourly_rate_cents' => $hourlyCents,
            'min_hours' => $minHours,
            'weekend_multiplier_bp' => 10000 + $weekendMarkupBp,
            'weekend_fixed_prices' => false,
            'cleaning_fee_cents' => $cleaningCents,
            'duration_prices' => $fixed === [] ? null : $fixed,
        ])->save();
    }

    /** @param array<string, mixed> $answers  years, company + the yes / no questions about the owner */
    public function insuranceOwner(Boat $boat, array $answers): void
    {
        $this->insurance($boat)->forceFill(['owner_answers' => $answers])->save();
    }

    /** @param array<string, string> $answers  the yes / no questions about the boat */
    public function insuranceBoat(Boat $boat, int $valueCents, array $answers): void
    {
        $this->insurance($boat)->forceFill(['boat_value_cents' => $valueCents, 'boat_answers' => ['captained' => 'yes'] + $answers])->save();
    }

    /** The owner's current policy (both insurance types until the Buoy cover comes, D24), certified as true. */
    public function policy(Boat $boat, string $carrier, string $number, CarbonImmutable $expiresOn, ?string $liability, bool $certified): void
    {
        $insurance = $this->insurance($boat);
        $insurance->forceFill([
            'carrier' => $carrier,
            'policy_number' => $number,
            'expires_on' => $expiresOn,
            'liability_limit' => $liability,
            'certified_at' => $certified ? ($insurance->certified_at ?? now()) : null,
            'status' => 'pending',
        ])->save();
    }

    /** The certificate of insurance (a private file, MediaPolicy: the owner who uploaded it and the admin). */
    public function certificate(Boat $boat, UploadedFile $file, User $owner): void
    {
        DB::transaction(function () use ($boat, $file, $owner): void {
            $insurance = $this->insurance($boat);
            $old = $insurance->certificate;
            $media = $this->media->addDocument($insurance, 'certificate', $file, $owner);
            $insurance->forceFill(['coi_media_id' => $media->getKey(), 'status' => 'pending'])->save();
            if ($old !== null) {
                $this->media->delete($old); // the file goes after the commit
            }
            $this->audit->record('boat.certificate_uploaded', $boat, [], ['file' => $media->original_name], actor: $owner);
        });
    }

    /** @param list<UploadedFile> $files already checked by SafeUpload */
    public function addPhotos(Boat $boat, array $files, User $owner): void
    {
        $this->photos->add($boat, $files, $owner);
    }

    public function makeCover(Boat $boat, Media $photo, User $owner): void
    {
        $this->photos->update($boat, $photo, null, 'first', $owner);
    }

    /** An unfinished draft deleted by its owner: its photos, certificate and the boat go for good (it was never on the site). */
    public function deleteDraft(Boat $boat, User $owner): void
    {
        DB::transaction(function () use ($boat, $owner) {
            if ($boat->insurance !== null) {
                $this->media->deleteAllFor($boat->insurance);
            }
            $this->media->deleteAllFor($boat); // the files go after the commit
            $this->audit->record('boat.listing_deleted', $boat, ['title' => $boat->title], [], actor: $owner);
            $boat->forceDelete();
        });
    }

    public function removePhoto(Boat $boat, Media $photo, User $owner): void
    {
        DB::transaction(fn () => $this->photos->delete($boat, $photo, $owner));
    }

    private function insurance(Boat $boat): BoatInsurance
    {
        $insurance = $boat->insurance ?? (new BoatInsurance)->forceFill(['boat_id' => $boat->getKey()]);
        $boat->setRelation('insurance', $insurance);

        return $insurance;
    }
}
