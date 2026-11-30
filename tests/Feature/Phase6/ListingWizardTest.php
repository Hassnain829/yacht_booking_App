<?php

namespace Tests\Feature\Phase6;

use App\Actions\Listing\StartListing;
use App\Enums\AmenityGroup;
use App\Enums\BoatStatus;
use App\Enums\BoatType;
use App\Models\Amenity;
use App\Models\Boat;
use App\Models\CancellationPolicy;
use App\Models\Harbor;
use App\Models\Media;
use App\Models\User;
use App\Services\ListingWizard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 6.2 — the listing wizard's boat details, saved on the server: one JSON PATCH per step (a FormRequest each),
 * the owner's own draft only (anyone else's — or a submitted listing — is a 404), photos through MediaService,
 * resuming at the step the owner reached, and deleting a draft. §8.2 set per endpoint.
 */
class ListingWizardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Boat $boat;

    private Harbor $harbor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->harbor = Harbor::factory()->create(['slug' => 'dusable', 'name' => 'DuSable Harbor']);
        CancellationPolicy::factory()->flexible()->create();
        CancellationPolicy::factory()->create();
        $this->owner = User::factory()->owner()->create();
        $this->boat = app(StartListing::class)->handle($this->owner, ['harbor' => 'dusable', 'year' => 2020, 'make' => 'Sea Ray', 'model' => '340 Sundancer', 'length_ft' => 38]);
    }

    /** @param  array<string, mixed>  $data */
    private function step(string $step, array $data, ?User $as = null, ?Boat $boat = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->patchJson('/list-your-boat/'.($boat ?? $this->boat)->ulid.'/'.$step, $data);
    }

    /** @return array<string, mixed> */
    private function wizardData(TestResponse $response): array
    {
        preg_match('/data-listing="([^"]+)"/', $response->getContent(), $match);

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_owner_opens_their_draft_and_nobody_else_can(): void
    {
        $feature = Amenity::factory()->create(['name' => 'Bluetooth audio', 'group' => AmenityGroup::Feature]);
        $data = $this->wizardData($this->actingAs($this->owner)->get("/list-your-boat/{$this->boat->ulid}")->assertOk()->assertSee('id="wizard-bar"', false));
        $this->assertSame([$this->boat->ulid, 'draft', 'intro', 'dusable', 'Sea Ray', 'power'], [$data['listing']['id'], $data['listing']['status'], $data['listing']['step'], $data['listing']['location']['harbor'], $data['listing']['specs']['make'], $data['listing']['specs']['type'] ?: 'power']);
        $this->assertContains([$feature->ulid, 'Bluetooth audio'], $data['options']['features']);
        $this->assertSame([['dusable', $this->harbor->listingLabel()]], $data['options']['harbors']);
        $this->assertSame(route('listing.location', $this->boat), $data['urls']['location']);
        $this->assertSame(ListingWizard::STEPS, $data['steps'], 'every step, availability → submit since 6.3');
        $this->assertSame([], $data['listing']['rules'], 'a new draft allows nothing until the owner picks (mockup)');

        auth()->logout();
        $this->get("/list-your-boat/{$this->boat->ulid}")->assertRedirect('/login');
        $this->actingAs(User::factory()->owner()->create())->get("/list-your-boat/{$this->boat->ulid}")->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/list-your-boat/{$this->boat->ulid}")->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->get("/list-your-boat/{$this->boat->ulid}")->assertForbidden();
        $house = Boat::factory()->create();
        $this->actingAs($this->owner)->get("/list-your-boat/{$house->ulid}")->assertNotFound();
        $this->get('/list-your-boat/not-a-ulid')->assertNotFound();

        $this->boat->forceFill(['status' => BoatStatus::PendingReview])->save();
        $this->get("/list-your-boat/{$this->boat->ulid}")->assertRedirect(route('owner.boats.index'));
        $this->step('title', ['title' => 'x', 'description' => 'y'])->assertNotFound();
    }

    public function test_each_boat_details_step_is_saved_and_the_owner_resumes_there(): void
    {
        $this->step('progress', ['step' => 'insuranceType'])->assertOk()->assertJsonPath('data.step', 'insuranceType');
        $this->step('insurance-type', ['insurance_type' => 'commercial', 'step' => 'location'])->assertOk()->assertJsonPath('data.insurance_type', 'commercial');
        $this->assertSame('commercial', $this->boat->insurance()->sole()->insurance_type);

        $this->step('location', ['type' => 'Marina slip', 'harbor' => 'dusable', 'slip' => 'B-12', 'dock' => 'Pier 3', 'street' => '', 'city' => '', 'state' => '', 'zip' => '', 'step' => 'title'])->assertOk();
        $this->boat->refresh();
        $this->assertSame(['Marina slip', $this->harbor->id, 'DuSable Harbor', 'B-12', 'Pier 3', null, 'Chicago', 'IL', 'US'], [$this->boat->location_type, $this->boat->harbor_id, $this->boat->marina_name, $this->boat->slip_number, $this->boat->dock_pier, $this->boat->street, $this->boat->city, $this->boat->state, $this->boat->country]);

        $this->step('location', ['type' => 'Marina mooring', 'harbor' => 'other', 'marina' => '', 'street' => '', 'zip' => '6060'])->assertUnprocessable()->assertJsonValidationErrors(['marina', 'street', 'city', 'state', 'zip']);
        $this->step('location', ['type' => 'Residence trailer', 'harbor' => '', 'street' => '1 E Pearson St', 'city' => 'Chicago', 'state' => 'IL', 'zip' => '60611', 'slip' => 'ignored'])->assertOk();
        $this->assertSame([null, null, null, '1 E Pearson St', '60611'], [$this->boat->fresh()->harbor_id, $this->boat->fresh()->marina_name, $this->boat->fresh()->slip_number, $this->boat->fresh()->street, $this->boat->fresh()->zip]);
        $this->step('location', ['type' => 'Houseboat dock'])->assertUnprocessable()->assertJsonValidationErrors(['type']);

        $this->step('title', ['title' => 'Sunset-ready Sea Ray in DuSable', 'description' => 'Two decks, a swim platform and a great sound system.', 'step' => 'cancellation'])->assertOk();
        $this->step('title', ['title' => str_repeat('x', 71), 'description' => '<script>alert(1)</script>'])->assertUnprocessable()->assertJsonValidationErrors(['title', 'description']);
        $this->step('cancellation', ['cancellation' => 'moderate', 'step' => 'rules'])->assertOk()->assertJsonPath('data.cancellation', 'moderate');
        $this->step('cancellation', ['cancellation' => 'lenient'])->assertUnprocessable();
        $this->step('rules', ['allowed' => ['Shoes', 'Alcohol', 'Swimming']])->assertOk();
        $this->assertNotContains('Alcohol', $this->boat->fresh()->rules['not_allowed']);
        $this->assertContains('Smoking', $this->boat->fresh()->rules['not_allowed']);
        $this->step('rules', ['allowed' => ['Fireworks']])->assertUnprocessable();
        $this->step('progress', ['step' => 'features'])->assertOk();
        $this->step('progress', ['step' => 'photos'])->assertOk();
        $this->assertEqualsCanonicalizing(['Shoes', 'Alcohol', 'Swimming'], $this->step('rules', ['allowed' => ['Shoes', 'Alcohol', 'Swimming']])->json('data.rules'));
        $this->assertSame([], $this->step('rules', ['allowed' => []])->json('data.rules'), 'nothing allowed stays nothing once saved');

        $this->step('specs', ['registration' => 'il1234ab', 'year' => 2020, 'make' => 'Other', 'make_other' => 'Lake Craft', 'model' => '34 Express', 'type' => 'sail', 'length' => 34, 'category' => 'Sloop', 'engines' => 1, 'horsepower' => 30, 'engine_year' => '', 'engine_type' => 'Inboard', 'staterooms' => 1, 'sleeps' => 2, 'beds' => 1, 'passengers' => 6, 'step' => 'specs'])
            ->assertOk()->assertJsonPath('data.specs.make', 'Other')->assertJsonPath('data.specs.make_other', 'Lake Craft');
        $boat = $this->boat->fresh();
        $this->assertSame(['IL1234AB', 'Lake Craft', BoatType::Sail, 'Sloop', 34, 6, null, 'specs'], [$boat->registration_no, $boat->make, $boat->type, $boat->category, $boat->length_ft, $boat->max_guests, $boat->engine_year, $boat->wizard_step]);
        $this->step('specs', ['registration' => 'IL 1234 AB', 'year' => 2020, 'make' => 'Sea Ray', 'model' => 'x', 'type' => 'sail', 'length' => 34, 'category' => 'Center console', 'passengers' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['registration', 'category', 'passengers']);

        $this->step('progress', ['step' => 'review'])->assertUnprocessable()->assertJsonValidationErrors(['step']); // not offered yet
        $this->assertSame('specs', $this->wizardData($this->get("/list-your-boat/{$this->boat->ulid}"))['listing']['step'], 'resumes where they were');
    }

    public function test_features_keep_the_admins_other_amenities(): void
    {
        $bluetooth = Amenity::factory()->create(['group' => AmenityGroup::Feature]);
        $kayak = Amenity::factory()->create(['group' => AmenityGroup::Extra]);
        $gps = Amenity::factory()->create(['group' => AmenityGroup::Navigation]);
        $cabin = Amenity::factory()->create(['group' => AmenityGroup::Cabin]);
        $this->boat->amenities()->attach($cabin);

        $this->step('features', ['amenities' => [$bluetooth->ulid, $kayak->ulid, $gps->ulid]])->assertOk()->assertJsonPath('data.extras', [$kayak->ulid]);
        $this->assertEqualsCanonicalizing([$bluetooth->id, $kayak->id, $gps->id, $cabin->id], $this->boat->amenities()->pluck('amenities.id')->all());
        $this->step('features', ['amenities' => [$cabin->ulid]])->assertUnprocessable(); // not one of the wizard's groups
        $this->step('features', ['amenities' => [$gps->ulid, $gps->ulid]])->assertUnprocessable();
    }

    public function test_photos_are_uploaded_reordered_and_removed(): void
    {
        Storage::fake('public');
        $url = "/list-your-boat/{$this->boat->ulid}/photos";

        $this->actingAs($this->owner)->post($url, ['photos' => [UploadedFile::fake()->image('a.jpg', 1200, 800), UploadedFile::fake()->image('b.png', 1200, 800)]], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonCount(2, 'data.photos');
        [$first, $second] = $this->boat->photos()->get()->all();
        $this->assertStringStartsWith('/storage/', (string) $first->url('card'));

        $this->actingAs($this->owner)->patchJson("{$url}/{$second->uuid}")->assertOk()->assertJsonPath('data.photos.0.id', $second->uuid);
        $this->deleteJson("{$url}/{$first->uuid}")->assertOk()->assertJsonCount(1, 'data.photos');
        $this->assertNull(Media::query()->find($first->id));

        $other = app(StartListing::class)->handle($this->owner, ['harbor' => null, 'year' => 2019, 'make' => 'Regal', 'model' => '33', 'length_ft' => 33]);
        $this->deleteJson("/list-your-boat/{$other->ulid}/photos/{$second->uuid}")->assertNotFound(); // a photo of another boat
        $this->post($url, ['photos' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->actingAs(User::factory()->owner()->create())->post($url, ['photos' => [UploadedFile::fake()->image('c.jpg')]], ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_an_owner_deletes_a_draft_but_nothing_else(): void
    {
        Storage::fake('public');
        $this->actingAs($this->owner)->post("/list-your-boat/{$this->boat->ulid}/photos", ['photos' => [UploadedFile::fake()->image('a.jpg', 1200, 800)]], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs(User::factory()->owner()->create())->delete("/list-your-boat/{$this->boat->ulid}")->assertNotFound();
        $this->actingAs($this->owner)->delete("/list-your-boat/{$this->boat->ulid}")->assertRedirect(route('owner.boats.index'));
        $this->assertNull(Boat::withTrashed()->find($this->boat->id));
        $this->assertSame(0, Media::query()->count());

        $submitted = app(StartListing::class)->handle($this->owner, ['harbor' => null, 'year' => 2019, 'make' => 'Regal', 'model' => '33', 'length_ft' => 33]);
        $submitted->forceFill(['status' => BoatStatus::ChangesRequested])->save();
        $this->delete("/list-your-boat/{$submitted->ulid}")->assertNotFound();
        $this->assertNotNull($submitted->fresh());
    }

    public function test_wizard_steps_are_rate_limited(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->step('progress', ['step' => 'location']);
        }
        $this->step('progress', ['step' => 'location'])->assertTooManyRequests();
    }
}
