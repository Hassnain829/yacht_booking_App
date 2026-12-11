<?php

namespace App\Services;

use App\Enums\AmenityGroup;
use App\Enums\BoatStatus;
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
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the owner's listing wizard, one step at a time (PLAN 6.2 / 6.3). Every value was validated by the step's
 * FormRequest; nothing here takes the status, the owner or the ownership from a request. The furthest step the owner
 * reached is kept (`wizard_step`): it only moves forward, one step at a time (canReach), so Save and exit / coming
 * back resumes there and steps can't be skipped. The submit (SubmitListing) checks everything again.
 *
 * A live boat (published, paused, approved — PLAN §7.7, 6.6) is edited through the same steps: text, photos, rules,
 * features and availability go live at once, while price, specs, location and insurance (GATED) wait in
 * `pending_changes` until the team approves them (applyStaged, through ListingReviewService).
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

    /** A live boat's steps that need the team's approval again (PLAN §7.7), in the order they are applied. */
    public const GATED = ['insuranceType', 'location', 'specs', 'operators', 'pricing', 'packagePricing', 'insuranceOwner', 'insuranceBoat', 'policy', 'certificate'];

    /** The statuses of a boat that is (or was) on the site: edits to it are re-approved. */
    public const LIVE = [BoatStatus::Published, BoatStatus::Paused, BoatStatus::Approved];

    /** True while applyStaged() replays approved changes (they are written, not staged again). */
    private bool $applying = false;

    public function __construct(private BoatPhotoService $photos, private MediaService $media, private AuditService $audit) {}

    public static function isLive(Boat $boat): bool
    {
        return in_array($boat->status, self::LIVE, true);
    }

    /**
     * On a live boat, keeps a gated step's values for the team instead of applying them (true = kept). JSON only:
     * dates as strings, the policy number encrypted.
     *
     * @param  list<mixed>  $arguments  the step method's arguments after the boat
     */
    private function stage(Boat $boat, string $step, array $arguments): bool
    {
        if ($this->applying || ! self::isLive($boat)) {
            return false;
        }
        $pending = $boat->pending_changes ?? [];
        $pending[$step] = $arguments;
        $boat->forceFill(['pending_changes' => $pending])->save();

        return true;
    }

    /**
     * The team approved a live boat's staged changes: apply them all, in order, and clear them.
     *
     * @return list<string> the steps applied
     */
    public function applyStaged(Boat $boat): array
    {
        $pending = $boat->pending_changes ?? [];
        $applied = [];
        $this->applying = true;
        try {
            foreach (self::GATED as $step) {
                if (! array_key_exists($step, $pending)) {
                    continue;
                }
                $args = $pending[$step];
                match ($step) {
                    'insuranceType' => $this->insuranceType($boat, ...$args),
                    'location' => $this->location($boat, ...$args),
                    'specs' => $this->specs($boat, ...$args),
                    'operators' => $this->operators($boat, ...$args),
                    'pricing' => $this->pricing($boat, $args[0], $args[1], $args[2], $args[3], array_map('intval', (array) $args[4])),
                    'packagePricing' => $this->packagePricing($boat, ...$args),
                    'insuranceOwner' => $this->insuranceOwner($boat, ...$args),
                    'insuranceBoat' => $this->insuranceBoat($boat, ...$args),
                    'policy' => $this->policy($boat, $args[0], Crypt::decryptString($args[1]), CarbonImmutable::parse($args[2], config('app.display_timezone')), $args[3], (bool) $args[4]),
                    'certificate' => $this->useCertificate($boat, (int) $args[0]),
                };
                $applied[] = $step;
            }
            if (isset($pending['photos'])) {
                $this->applyPhotos($boat, $pending['photos']);
                $applied[] = 'photos';
            }
        } finally {
            $this->applying = false;
        }
        $boat->forceFill(['pending_changes' => null, 'changes_submitted_at' => null])->save();

        return $applied;
    }

    /** The team declined a live boat's staged changes: drop them (and a certificate or photos uploaded with them). */
    public function discardStaged(Boat $boat): void
    {
        $certificate = $boat->pending_changes['certificate'][0] ?? null;
        if ($certificate !== null && ($media = Media::query()->find($certificate)) !== null) {
            $this->media->delete($media);
        }
        $boat->pendingPhotos()->get()->each(fn (Media $photo) => $this->media->delete($photo));
        $boat->unsetRelation('pendingPhotos');
        $boat->forceFill(['pending_changes' => null, 'changes_submitted_at' => null])->save();
    }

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
        if ($this->stage($boat, 'insuranceType', [$type])) {
            return;
        }
        $this->insurance($boat)->forceFill(['insurance_type' => $type])->save();
    }

    /**
     * @param  array{type: string, harbor: ?string, marina: ?string, slip: ?string, dock: ?string, street: ?string, city: ?string, state: ?string, zip: ?string}  $location
     */
    public function location(Boat $boat, array $location): void
    {
        if ($this->stage($boat, 'location', [$location])) {
            return;
        }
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
        if ($this->stage($boat, 'specs', [$specs])) {
            return;
        }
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
        if ($this->stage($boat, 'operators', [$captainSource, $fishing, $durations, $fuel])) {
            return;
        }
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
        if ($this->stage($boat, 'pricing', [$hourlyCents, $minHours, $weekendMarkupBp, $cleaningCents, $fixedCents])) {
            return;
        }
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
        if ($this->stage($boat, 'insuranceOwner', [$answers])) {
            return;
        }
        $this->insurance($boat)->forceFill(['owner_answers' => $answers])->save();
    }

    /** @param array<string, string> $answers  the yes / no questions about the boat */
    public function insuranceBoat(Boat $boat, int $valueCents, array $answers): void
    {
        if ($this->stage($boat, 'insuranceBoat', [$valueCents, $answers])) {
            return;
        }
        $this->insurance($boat)->forceFill(['boat_value_cents' => $valueCents, 'boat_answers' => ['captained' => 'yes'] + $answers])->save();
    }

    /** The owner's current policy (both insurance types until the Buoy cover comes, D24), certified as true. */
    public function policy(Boat $boat, string $carrier, string $number, CarbonImmutable $expiresOn, ?string $liability, bool $certified): void
    {
        if ($this->stage($boat, 'policy', [$carrier, Crypt::encryptString($number), $expiresOn->toDateString(), $liability, $certified])) {
            return;
        }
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
            if (! $insurance->exists) {
                $insurance->save();
            }
            $media = $this->media->addDocument($insurance, 'certificate', $file, $owner);
            $this->audit->record('boat.certificate_uploaded', $boat, [], ['file' => $media->original_name], actor: $owner);
            if (self::isLive($boat)) {
                // A live boat keeps its checked certificate until the team approves the new one.
                $staged = $boat->pending_changes['certificate'][0] ?? null;
                $this->stage($boat, 'certificate', [$media->getKey()]);
                if ($staged !== null && ($previous = Media::query()->find($staged)) !== null) {
                    $this->media->delete($previous);
                }

                return;
            }
            $this->useCertificate($boat, $media->getKey());
        });
    }

    /** The certificate in use from now on (the old one's file goes after the commit). */
    private function useCertificate(Boat $boat, int $mediaId): void
    {
        $insurance = $this->insurance($boat);
        $old = $insurance->certificate;
        $insurance->forceFill(['coi_media_id' => $mediaId, 'status' => 'pending'])->save();
        $insurance->unsetRelation('certificate');
        if ($old !== null && $old->getKey() !== $mediaId) {
            $this->media->delete($old);
        }
    }

    /**
     * Durations & pricing from Manage a boat (6.5, Boatsetter-style): the lengths offered, a package price for each
     * (Suggested from our rate table, or the owner's own), the weekend markup, fuel & cleaning and — when the owner
     * supplies the captain — the captain's price per length. On a live boat it waits for the team (GATED).
     *
     * @param  list<int>  $durations
     * @param  array<int|string, int>  $prices  hours → cents
     * @param  array<int|string, int>  $captainPrices  hours → cents (owner captains only)
     */
    public function packagePricing(Boat $boat, string $mode, array $durations, int $minHours, int $hourlyCents, int $weekendMarkupBp, int $cleaningCents, array $prices, array $captainPrices): void
    {
        if ($this->stage($boat, 'packagePricing', [$mode, $durations, $minHours, $hourlyCents, $weekendMarkupBp, $cleaningCents, $prices, $captainPrices])) {
            return;
        }
        sort($durations);
        $keep = fn (array $map) => (fn (array $m) => $m === [] ? null : $m)(array_filter(
            array_map('intval', array_intersect_key($map, array_flip(array_map('strval', $durations)))),
            fn (int $cents, $hours) => (int) $hours >= $minHours && $cents > 0,
            ARRAY_FILTER_USE_BOTH,
        ));
        $boat->fill([
            'pricing_mode' => $mode,
            'durations' => $durations,
            'min_hours' => $minHours,
            'hourly_rate_cents' => $hourlyCents,
            'weekend_multiplier_bp' => 10000 + $weekendMarkupBp,
            'weekend_fixed_prices' => false,
            'cleaning_fee_cents' => $cleaningCents,
            'duration_prices' => $keep($prices),
            'captain_prices' => $boat->captain_source?->value === 'owner' ? $keep($captainPrices) : null,
        ])->save();
    }

    /**
     * New photos. On a live boat they wait for the team (D25): kept apart (`photos_pending`, never on the site) until
     * the changes are approved.
     *
     * @param  list<UploadedFile>  $files  already checked by SafeUpload
     */
    public function addPhotos(Boat $boat, array $files, User $owner): void
    {
        if (! self::isLive($boat)) {
            $this->photos->add($boat, $files, $owner);

            return;
        }
        DB::transaction(function () use ($boat, $files, $owner): void {
            $staged = $this->stagedPhotos($boat);
            if (count($this->photoIds($boat, $staged)) + count($files) > BoatPhotoService::MAX_PHOTOS) {
                throw ValidationException::withMessages(['photos' => 'A boat can have at most '.BoatPhotoService::MAX_PHOTOS.' photos. Delete some first.']);
            }
            foreach ($files as $file) {
                $staged['add'][] = $this->media->addImage($boat, 'photos_pending', $file, $owner, $boat->title)->uuid;
            }
            $this->stagePhotos($boat, $staged);
            $this->audit->record('boat.photos_staged', $boat, [], ['added' => count($files)], actor: $owner);
        });
    }

    /** The cover photo. On a live boat the new cover waits for the team (D25). */
    public function makeCover(Boat $boat, Media $photo, User $owner): void
    {
        if (! self::isLive($boat)) {
            $this->photos->update($boat, $photo, null, 'first', $owner);

            return;
        }
        $staged = $this->stagedPhotos($boat);
        $liveCover = $boat->photos()->value('uuid');
        $staged['cover'] = $photo->uuid === $liveCover ? null : $photo->uuid;
        $this->stagePhotos($boat, $staged);
    }

    /**
     * A photo removed. On a live boat (D25) a photo still waiting for the team goes at once; one on the site stays
     * until the team approves, and the boat must keep the minimum number of photos.
     */
    public function removePhoto(Boat $boat, Media $photo, User $owner): void
    {
        if (! self::isLive($boat)) {
            DB::transaction(fn () => $this->photos->delete($boat, $photo, $owner));

            return;
        }
        DB::transaction(function () use ($boat, $photo, $owner): void {
            $staged = $this->stagedPhotos($boat);
            if ($photo->collection === 'photos_pending') {
                $staged['add'] = array_values(array_diff($staged['add'], [$photo->uuid]));
                $this->media->delete($photo);
            } else {
                $min = (int) config('listing.rules_engine.min_photos');
                if (count($this->photoIds($boat, $staged)) - 1 < $min) {
                    throw ValidationException::withMessages(['photos' => "Your boat needs at least {$min} photos. Add another one before you remove this one."]);
                }
                $staged['remove'] = array_values(array_unique([...$staged['remove'], $photo->uuid]));
            }
            if ($staged['cover'] === $photo->uuid) {
                $staged['cover'] = null;
            }
            $this->stagePhotos($boat, $staged);
            $this->audit->record('boat.photo_removal_staged', $boat, ['photo' => $photo->uuid], [], actor: $owner);
        });
    }

    /**
     * The photos as they will be once the team approves (D25): the boat's photos less the ones being removed, then
     * the new ones, with the new cover first. A draft's photos are simply its photos.
     *
     * @return list<array{media: Media, pending: bool}>
     */
    public static function photosAfterReview(Boat $boat): array
    {
        $boat->loadMissing(['photos', 'pendingPhotos']);
        $staged = $boat->pending_changes['photos'] ?? null;
        $photos = $boat->photos->reject(fn (Media $photo) => in_array($photo->uuid, (array) ($staged['remove'] ?? []), true))
            ->map(fn (Media $photo) => ['media' => $photo, 'pending' => false]);
        if ($staged !== null) {
            $added = $boat->pendingPhotos->keyBy('uuid');
            foreach ((array) ($staged['add'] ?? []) as $uuid) {
                if ($added->has($uuid)) {
                    $photos->push(['media' => $added[$uuid], 'pending' => true]);
                }
            }
            if (($cover = $staged['cover'] ?? null) !== null) {
                $photos = $photos->sortBy(fn (array $photo) => $photo['media']->uuid === $cover ? 0 : 1, SORT_NUMERIC, false);
            }
        }

        return $photos->values()->all();
    }

    /** @return array{add: list<string>, remove: list<string>, cover: ?string} */
    private function stagedPhotos(Boat $boat): array
    {
        $staged = $boat->pending_changes['photos'] ?? [];

        return ['add' => array_values((array) ($staged['add'] ?? [])), 'remove' => array_values((array) ($staged['remove'] ?? [])), 'cover' => $staged['cover'] ?? null];
    }

    /** @param  array{add: list<string>, remove: list<string>, cover: ?string}  $staged */
    private function stagePhotos(Boat $boat, array $staged): void
    {
        $pending = $boat->pending_changes ?? [];
        if ($staged['add'] === [] && $staged['remove'] === [] && $staged['cover'] === null) {
            unset($pending['photos']);
        } else {
            $pending['photos'] = $staged;
        }
        $boat->forceFill(['pending_changes' => $pending === [] ? null : $pending])->save();
        $boat->unsetRelation('photos')->unsetRelation('pendingPhotos');
    }

    /**
     * @param  array{add: list<string>, remove: list<string>, cover: ?string}  $staged
     * @return list<string> the photos the boat will have
     */
    private function photoIds(Boat $boat, array $staged): array
    {
        return array_values(array_diff([...$boat->photos()->pluck('uuid')->all(), ...$staged['add']], $staged['remove']));
    }

    /** The team approved the photo changes (D25): removed photos go, new ones join the gallery, the cover moves first. */
    private function applyPhotos(Boat $boat, array $staged): void
    {
        foreach ((array) ($staged['remove'] ?? []) as $uuid) {
            if (($photo = $boat->photos()->where('uuid', $uuid)->first()) !== null) {
                $this->media->delete($photo);
            }
        }
        $next = (int) $boat->photos()->max('sort') + 1;
        foreach ((array) ($staged['add'] ?? []) as $uuid) {
            $boat->pendingPhotos()->where('uuid', $uuid)->first()?->forceFill(['collection' => 'photos', 'sort' => $next++])->save();
        }
        $ids = $boat->photos()->pluck('id', 'uuid')->all();
        $cover = $staged['cover'] ?? null;
        if ($cover !== null && isset($ids[$cover])) {
            $ids = [$cover => $ids[$cover]] + $ids;
        }
        foreach (array_values($ids) as $sort => $id) {
            Media::query()->whereKey($id)->update(['sort' => $sort]);
        }
        $boat->unsetRelation('photos')->unsetRelation('pendingPhotos');
        PublicCatalog::flushAfterCommit();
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

    private function insurance(Boat $boat): BoatInsurance
    {
        $insurance = $boat->insurance ?? (new BoatInsurance)->forceFill(['boat_id' => $boat->getKey()]);
        $boat->setRelation('insurance', $insurance);

        return $insurance;
    }
}
