<?php

namespace Tests\Concerns;

use App\Actions\Listing\StartListing;
use App\Models\Boat;
use App\Models\CancellationPolicy;
use App\Models\Harbor;
use App\Models\User;
use App\Services\MediaService;
use App\Support\Listing\ListingChecklist;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Owner listings for the Phase 6 tests, built the way an owner does it: Get started, then every wizard step over HTTP
 * in order (6.2 / 6.3), photos and the insurance certificate uploaded, and — for the review tests — submitted.
 * Image encoding is skipped (InstantMediaService); the photo pipeline has its own tests.
 */
trait MakesListings
{
    protected const CERTIFICATE_PDF = "%PDF-1.4\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF\n";

    protected function setUpListings(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->app->bind(MediaService::class, InstantMediaService::class);
        Harbor::query()->where('slug', 'dusable')->exists() || Harbor::factory()->create(['slug' => 'dusable', 'name' => 'DuSable Harbor', 'area' => 'Downtown']);
        CancellationPolicy::query()->where('slug', 'flexible')->exists() || CancellationPolicy::factory()->flexible()->create();
    }

    protected function startListing(User $owner): Boat
    {
        return app(StartListing::class)->handle($owner, ['harbor' => 'dusable', 'year' => 2020, 'make' => 'Sea Ray', 'model' => '340 Sundancer', 'length_ft' => 38]);
    }

    /** @param  array<string, mixed>  $data */
    protected function listingStep(User $owner, Boat $boat, string $step, array $data): TestResponse
    {
        return $this->actingAs($owner)->patchJson("/list-your-boat/{$boat->ulid}/{$step}", $data);
    }

    /** Every step up to the review page (wizard_step = review), like the browser sends them. */
    protected function listingReadyToSubmit(User $owner, string $insurance = 'recreational'): Boat
    {
        $boat = $this->startListing($owner);
        $ok = fn (string $step, array $data) => $this->listingStep($owner, $boat, $step, $data)->assertOk();

        $ok('progress', ['step' => 'insuranceType']);
        $ok('insurance-type', ['insurance_type' => $insurance, 'step' => 'location']);
        $ok('location', ['type' => 'Marina slip', 'harbor' => 'dusable', 'slip' => 'B-12', 'dock' => 'Pier 3', 'step' => 'title']);
        $ok('title', ['title' => 'Sunset-ready Sea Ray in DuSable', 'description' => 'Two decks, a swim platform and a great sound system.', 'step' => 'cancellation']);
        $ok('cancellation', ['cancellation' => 'flexible', 'step' => 'rules']);
        $ok('rules', ['allowed' => ['Shoes', 'Swimming'], 'step' => 'features']);
        $ok('features', ['amenities' => [], 'step' => 'photos']);
        $this->actingAs($owner)->post("/list-your-boat/{$boat->ulid}/photos", ['photos' => array_map(fn (int $i) => UploadedFile::fake()->image("p{$i}.jpg", 1200, 800), range(1, 4))], ['Accept' => 'application/json'])->assertOk();
        $ok('progress', ['step' => 'specs']);
        $ok('specs', $this->listingSpecs() + ['step' => 'availability']);
        $ok('availability', ['mode' => 'default', 'step' => 'advance']);
        $ok('advance', ['advance_notice' => '6h', 'step' => 'multi']);
        $ok('multi', ['allow' => 'yes', 'buffer' => '1h', 'step' => 'operators']);
        $ok('operators', ['captain' => 'platform', 'fishing_charter' => 'no', 'durations' => [2, 3, 4], 'fuel' => 'renter', 'step' => 'pricing']);
        $ok('pricing', ['hourly' => '325', 'min_hours' => 2, 'weekend_markup_bp' => 1500, 'cleaning_fee' => '75', 'fixed' => [], 'step' => $insurance === 'recreational' ? 'insurance' : 'policy']);
        if ($insurance === 'recreational') {
            $ok('progress', ['step' => 'insuranceOwner']);
            $ok('insurance-owner', $this->ownerAnswers() + ['step' => 'insuranceBoat']);
            $ok('insurance-boat', $this->boatAnswers() + ['step' => 'policy']);
        }
        $this->uploadCertificate($owner, $boat)->assertOk();
        $ok('policy', $this->policyAnswers($insurance) + ['step' => 'review']);

        return $boat->fresh();
    }

    /** A listing waiting for the team's review (6.4). */
    protected function submittedListing(User $owner, string $insurance = 'recreational'): Boat
    {
        $boat = $this->listingReadyToSubmit($owner, $insurance);
        $this->submitListing($owner, $boat)->assertOk();

        return $boat->fresh();
    }

    protected function submitListing(User $owner, Boat $boat, string $phone = '(312) 555-0100', ?string $key = null): TestResponse
    {
        return $this->actingAs($owner)->postJson("/list-your-boat/{$boat->ulid}/submit", ['phone' => $phone, 'standards' => true], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    protected function uploadCertificate(User $owner, Boat $boat, ?UploadedFile $file = null): TestResponse
    {
        return $this->actingAs($owner)->post("/list-your-boat/{$boat->ulid}/certificate", ['certificate' => $file ?? UploadedFile::fake()->createWithContent('coi.pdf', self::CERTIFICATE_PDF)], ['Accept' => 'application/json']);
    }

    /** @return array<string, mixed> */
    protected function listingSpecs(): array
    {
        return ['registration' => 'IL1234AB', 'year' => 2020, 'make' => 'Sea Ray', 'make_other' => '', 'model' => '340 Sundancer', 'type' => 'power', 'length' => 38,
            'category' => config('listing.categories_by_type')['Power'][0], 'engines' => 2, 'horsepower' => 600, 'engine_year' => '', 'engine_type' => '',
            'staterooms' => 1, 'sleeps' => 4, 'beds' => 2, 'passengers' => 12];
    }

    /** @return array<string, mixed> */
    protected function ownerAnswers(): array
    {
        return ['years' => 5, 'company' => 'Lake Charters LLC'] + array_fill_keys(ListingChecklist::OWNER_QUESTIONS, 'no');
    }

    /** @return array<string, mixed> */
    protected function boatAnswers(): array
    {
        return ['value' => 250000] + array_merge(array_fill_keys(ListingChecklist::BOAT_QUESTIONS, 'no'), ['seaworthy' => 'yes']);
    }

    /** @return array<string, mixed> */
    protected function policyAnswers(string $insurance = 'recreational'): array
    {
        return ['carrier' => 'Lakeshore Marine', 'policy' => 'lm-12345', 'expires' => now()->addYear()->toDateString(), 'liability' => $insurance === 'commercial' ? '$1,000,000' : null, 'certify' => true];
    }
}
