<?php

namespace Tests\Feature\Phase6;

use App\Enums\BoatStatus;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\Media;
use App\Models\User;
use App\Notifications\ListingSubmitted;
use App\Notifications\NewListingSubmitted;
use App\Support\StartTimes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\MakesListings;
use Tests\TestCase;

/**
 * Phase 6.3 — the wizard from availability to Submit, saved on the server: start times, advance notice, several trips
 * a day, captain (always, D24) / lengths / fuel, the price, the Buoy-style insurance answers, the policy and its
 * certificate (a private file), and Submit — the whole listing checked again from the database, steps in order only.
 */
class ListingSubmitTest extends TestCase
{
    use MakesListings, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListings();
        $this->owner = User::factory()->owner()->create(['phone' => null]);
    }

    /** A draft whose wizard is at `$step` (the steps before it saved through the real endpoints). */
    private function draftAt(string $step): Boat
    {
        $boat = $this->startListing($this->owner);
        $boat->forceFill(['wizard_step' => $step])->save();

        return $boat;
    }

    public function test_availability_notice_and_trips_a_day_are_saved(): void
    {
        $boat = $this->draftAt('specs');
        $this->listingStep($this->owner, $boat, 'availability', ['mode' => 'default', 'step' => 'advance'])->assertUnprocessable()->assertJsonValidationErrors(['step']); // one step at a time
        $this->listingStep($this->owner, $boat, 'availability', ['mode' => 'default', 'step' => 'availability'])->assertOk()->assertJsonPath('data.availability.mode', 'default');
        $this->assertSame(array_fill(0, 7, StartTimes::defaults()), $boat->availabilityRules()->get()->pluck('start_times')->all());

        $days = array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], ['on' => false, 'start' => '08:00', 'end' => '18:00']);
        $days['sat'] = ['on' => true, 'start' => '09:00', 'end' => '10:30'];
        $this->listingStep($this->owner, $boat, 'availability', ['mode' => 'custom', 'days' => $days])->assertOk()
            ->assertJsonPath('data.availability.mode', 'custom')->assertJsonPath('data.availability.days.sat', ['on' => true, 'start' => '09:00', 'end' => '10:30']);
        $this->assertSame(['09:00', '09:30', '10:00', '10:30'], $boat->availabilityRules()->where('weekday', 6)->value('start_times'));
        $this->assertFalse((bool) $boat->availabilityRules()->where('weekday', 0)->value('is_open'));

        $this->listingStep($this->owner, $boat, 'availability', ['mode' => 'custom', 'days' => array_fill_keys(array_keys($days), ['on' => false, 'start' => '08:00', 'end' => '18:00'])])->assertJsonValidationErrors(['days']);
        $this->listingStep($this->owner, $boat, 'availability', ['mode' => 'custom', 'days' => ['sat' => ['on' => true, 'start' => '12:00', 'end' => '09:00']] + $days])->assertJsonValidationErrors(['days.sat']);
        $this->listingStep($this->owner, $boat, 'availability', ['mode' => 'custom', 'days' => ['sat' => ['on' => true, 'start' => '09:15', 'end' => '23:00']] + $days])->assertJsonValidationErrors(['days.sat.start', 'days.sat.end']);

        $this->listingStep($this->owner, $boat, 'advance', ['advance_notice' => '6h', 'step' => 'advance'])->assertOk()->assertJsonPath('data.advance_notice', '6h');
        $this->listingStep($this->owner, $boat, 'advance', ['advance_notice' => '2h'])->assertJsonValidationErrors(['advance_notice']);
        $this->listingStep($this->owner, $boat, 'multi', ['allow' => 'yes', 'buffer' => '30m', 'step' => 'multi'])->assertOk();
        $this->listingStep($this->owner, $boat, 'multi', ['allow' => 'yes', 'buffer' => null])->assertJsonValidationErrors(['buffer']);
        $boat->refresh();
        $this->assertSame([360, true, 30, 'multi'], [$boat->advance_notice_minutes, $boat->allow_multiple_bookings, $boat->buffer_minutes, $boat->wizard_step]);
    }

    public function test_captain_lengths_fuel_and_the_price(): void
    {
        $boat = $this->draftAt('multi');
        $this->listingStep($this->owner, $boat, 'operators', ['captain' => 'owner', 'fishing_charter' => 'yes', 'durations' => [4, 3], 'fuel' => 'owner', 'step' => 'operators'])->assertOk()
            ->assertJsonPath('data.operators.captain_network', 'no')->assertJsonPath('data.durations', [3, 4]);
        $boat->refresh();
        $this->assertSame(['owner', true, [3, 4], 'owner', false, 3], [$boat->captain_source->value, $boat->fishing_charter, $boat->durations, $boat->fuel_policy, $boat->renter_operated_allowed, $boat->min_hours]);
        $this->listingStep($this->owner, $boat, 'operators', ['captain' => 'renter', 'fishing_charter' => 'no', 'durations' => [5, 5], 'fuel' => 'nobody'])->assertJsonValidationErrors(['captain', 'durations.0', 'fuel']);
        $this->listingStep($this->owner, $boat, 'operators', ['captain' => 'platform', 'fishing_charter' => 'no', 'durations' => [], 'fuel' => 'renter'])->assertJsonValidationErrors(['durations']);

        $this->listingStep($this->owner, $boat, 'pricing', ['hourly' => '1,250.50', 'min_hours' => 3, 'weekend_markup_bp' => 1500, 'cleaning_fee' => '75', 'fixed' => ['4' => '4,000', '3' => ''], 'step' => 'pricing'])->assertOk()
            ->assertJsonPath('data.pricing.hourly', '1250.50')->assertJsonPath('data.pricing.fixed', ['4' => '4000']);
        $boat->refresh();
        $this->assertSame([125050, 3, 11500, 7500, ['4' => 400000], false], [$boat->hourly_rate_cents, $boat->min_hours, $boat->weekend_multiplier_bp, $boat->cleaning_fee_cents, $boat->duration_prices, (bool) $boat->weekend_fixed_prices]);

        $this->listingStep($this->owner, $boat, 'pricing', ['hourly' => '12', 'min_hours' => 2, 'weekend_markup_bp' => 1234, 'cleaning_fee' => 'free', 'fixed' => ['8' => '900']])
            ->assertJsonValidationErrors(['min_hours', 'weekend_markup_bp', 'cleaning_fee']);
        $this->listingStep($this->owner, $boat, 'pricing', ['hourly' => '30', 'min_hours' => 3, 'weekend_markup_bp' => 0, 'fixed' => ['8' => '900']])->assertJsonValidationErrors(['hourly', 'fixed']);
        $this->listingStep($this->owner, $boat, 'operators', ['captain' => 'platform', 'fishing_charter' => 'no', 'durations' => [2], 'fuel' => 'renter'])->assertOk();
        $this->assertSame([2, null], [$boat->fresh()->min_hours, $boat->fresh()->duration_prices], 'a minimum or fixed price for a length no longer offered goes');
    }

    public function test_insurance_answers_policy_and_a_private_certificate(): void
    {
        $boat = $this->draftAt('pricing');
        $this->listingStep($this->owner, $boat, 'insurance-type', ['insurance_type' => 'recreational'])->assertOk();
        $this->listingStep($this->owner, $boat, 'insurance-owner', array_merge($this->ownerAnswers(), ['claims' => 'maybe', 'company' => '<b>x</b>']))->assertJsonValidationErrors(['claims', 'company']);
        $this->listingStep($this->owner, $boat, 'progress', ['step' => 'insurance'])->assertOk();
        $this->listingStep($this->owner, $boat, 'insurance-owner', $this->ownerAnswers() + ['step' => 'insuranceOwner'])->assertOk()->assertJsonPath('data.insurance_owner.years', '5');
        $this->listingStep($this->owner, $boat, 'insurance-boat', ['captained' => 'no'] + $this->boatAnswers())->assertOk()->assertJsonPath('data.insurance_boat.captained', 'yes');
        $this->assertSame(25000000, $boat->insurance()->value('boat_value_cents'));

        // The certificate: content-checked, private, the owner's and the admin's only
        $this->uploadCertificate($this->owner, $boat, UploadedFile::fake()->createWithContent('coi.txt', 'not a pdf'))->assertJsonValidationErrors(['certificate']);
        $this->uploadCertificate($this->owner, $boat)->assertOk()->assertJsonPath('data.policy.coi', 'coi.pdf');
        $first = Media::query()->where('collection', 'certificate')->sole();
        $this->assertSame('local', $first->disk);
        $this->get(route('files.show', $first))->assertOk();
        $this->actingAs(User::factory()->owner()->create())->get(route('files.show', $first))->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->get(route('files.show', $first))->assertOk();
        $this->uploadCertificate($this->owner, $boat)->assertOk();
        $this->assertNull(Media::query()->find($first->id), 'a new certificate replaces the old one');

        $this->listingStep($this->owner, $boat, 'policy', ['carrier' => 'Lakeshore Marine', 'policy' => 'x', 'expires' => now()->subDay()->toDateString(), 'certify' => false])
            ->assertJsonValidationErrors(['policy', 'expires', 'certify']);
        $this->listingStep($this->owner, $boat, 'policy', $this->policyAnswers())->assertOk()->assertJsonPath('data.policy.policy', 'LM-12345')->assertJsonPath('data.policy.certify', true);
        $this->assertNotSame('LM-12345', DB::table('boat_insurances')->value('policy_number'), 'the policy number is encrypted');
    }

    public function test_submit_checks_everything_again_and_the_listing_waits_for_review(): void
    {
        Notification::fake();
        $boat = $this->listingReadyToSubmit($this->owner);
        $page = $this->actingAs($this->owner)->get("/list-your-boat/{$boat->ulid}")->assertOk();
        $this->assertStringContainsString('"step":"review"', html_entity_decode($page->getContent(), ENT_QUOTES));

        $this->submitListing($this->owner, $boat, '555')->assertJsonValidationErrors(['phone']);
        $key = (string) Str::uuid();
        $this->submitListing($this->owner, $boat, '(312) 555-0100', $key)->assertOk()->assertJsonPath('data.status', 'pending_review');
        $this->submitListing($this->owner, $boat, '(312) 555-0100', $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        $boat->refresh();
        $this->assertSame(BoatStatus::PendingReview, $boat->status);
        $this->assertNotNull($boat->submitted_at);
        $this->assertSame('(312) 555-0100', $this->owner->fresh()->phone);
        $this->assertSame(1, AuditLog::query()->where('action', 'listing.submitted')->count());
        Notification::assertSentTo($this->owner, ListingSubmitted::class);
        Notification::assertSentOnDemand(NewListingSubmitted::class);

        // With the team now: no more edits, back to My boats
        $this->listingStep($this->owner, $boat, 'title', ['title' => 'x', 'description' => 'y'])->assertNotFound();
        $this->submitListing($this->owner, $boat)->assertNotFound();
        $this->get("/list-your-boat/{$boat->ulid}")->assertRedirect(route('owner.boats.index'));
        $this->get('/owner/boats')->assertSee('Pending review')->assertSee('Our team reviews new listings within 2 business days');
    }

    public function test_skipping_steps_or_missing_pieces_are_refused(): void
    {
        Notification::fake();
        $boat = $this->draftAt('specs');
        $this->listingStep($this->owner, $boat, 'progress', ['step' => 'review'])->assertJsonValidationErrors(['step']);
        $this->submitListing($this->owner, $boat)->assertUnprocessable()->assertJsonValidationErrors(['steps.availability']);

        $ready = $this->listingReadyToSubmit(User::factory()->owner()->create());
        $owner = $ready->owner;
        $ready->insurance->certificate()->delete();
        $ready->photos()->limit(1)->delete();
        $this->submitListing($owner, $ready)->assertUnprocessable()->assertJsonValidationErrors(['steps.photos', 'steps.policy']);
        $this->assertSame(BoatStatus::Draft, $ready->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_commercial_operators_skip_the_recreational_questions(): void
    {
        Notification::fake();
        $boat = $this->listingReadyToSubmit($this->owner, 'commercial');
        $this->assertSame('$1,000,000', $boat->insurance->liability_limit);
        $this->listingStep($this->owner, $boat, 'insurance-owner', $this->ownerAnswers())->assertJsonValidationErrors(['step']);
        $this->listingStep($this->owner, $boat, 'policy', ['liability' => null] + $this->policyAnswers('commercial'))->assertJsonValidationErrors(['liability']);
        $this->submitListing($this->owner, $boat)->assertOk();
    }

    public function test_only_the_owner_reaches_these_steps(): void
    {
        $boat = $this->draftAt('specs');
        $url = "/list-your-boat/{$boat->ulid}";
        $this->patchJson("{$url}/availability", ['mode' => 'default'])->assertUnauthorized();
        $this->actingAs(User::factory()->owner()->create())->patchJson("{$url}/availability", ['mode' => 'default'])->assertNotFound();
        $this->actingAs(User::factory()->owner()->create())->postJson("{$url}/certificate")->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->patchJson("{$url}/pricing", ['hourly' => '300'])->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->postJson("{$url}/submit", ['phone' => '3125550100', 'standards' => true], ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
    }
}
