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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Saves the owner's listing wizard, one step at a time (PLAN 6.2). Every value was validated by the step's
 * FormRequest; nothing here takes the status, the owner or the ownership from a request. The wizard step the owner
 * reached is kept (`wizard_step`), so Save and exit / coming back resumes there.
 */
class ListingWizard
{
    /** The steps the wizard has, in order (the browser's ids); later steps are added as they are built (6.3). */
    public const STEPS = ['intro', 'insuranceType', 'location', 'title', 'cancellation', 'rules', 'features', 'photos', 'specs'];

    public function __construct(private BoatPhotoService $photos, private MediaService $media, private AuditService $audit) {}

    public function reached(Boat $boat, ?string $step): void
    {
        if ($step !== null && in_array($step, self::STEPS, true)) {
            $boat->forceFill(['wizard_step' => $step])->save();
        }
    }

    public function insuranceType(Boat $boat, string $type): void
    {
        $insurance = $boat->insurance ?? (new BoatInsurance)->forceFill(['boat_id' => $boat->getKey()]);
        $insurance->forceFill(['insurance_type' => $type])->save();
        $boat->setRelation('insurance', $insurance);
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

    /** @param list<UploadedFile> $files already checked by SafeUpload */
    public function addPhotos(Boat $boat, array $files, User $owner): void
    {
        $this->photos->add($boat, $files, $owner);
    }

    public function makeCover(Boat $boat, Media $photo, User $owner): void
    {
        $this->photos->update($boat, $photo, null, 'first', $owner);
    }

    /** An unfinished draft deleted by its owner: its photos and the boat go for good (it was never on the site). */
    public function deleteDraft(Boat $boat, User $owner): void
    {
        DB::transaction(function () use ($boat, $owner) {
            $this->media->deleteAllFor($boat); // the files go after the commit
            $this->audit->record('boat.listing_deleted', $boat, ['title' => $boat->title], [], actor: $owner);
            $boat->forceDelete();
        });
    }

    public function removePhoto(Boat $boat, Media $photo, User $owner): void
    {
        DB::transaction(fn () => $this->photos->delete($boat, $photo, $owner));
    }
}
