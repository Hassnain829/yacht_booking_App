<?php

namespace Tests\Feature\Phase6;

use App\Enums\BoatStatus;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\Media;
use App\Models\User;
use App\Notifications\InsuranceExpired;
use App\Notifications\InsuranceExpiringSoon;
use App\Notifications\ListingChangesApproved;
use App\Notifications\ListingChangesDeclined;
use App\Notifications\ListingChangesSubmitted;
use App\Services\ListingReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\MakesListings;
use Tests\TestCase;

/**
 * Phase 6.6 — a live boat's listing, edited through the same wizard: text, rules and availability go live at once;
 * price, specs, location, insurance and (D25, Phase7/LivePhotoReviewTest) photos wait for the team (pending_changes), who approve or decline them in
 * Listing reviews → Edits to review. The nightly insurance check reminds the owner, then stops bookings when the
 * policy expired; an approved new policy turns them back on.
 */
class LiveListingEditsTest extends TestCase
{
    use MakesListings, RefreshDatabase;

    private const PASSWORD = 'Local-Test-2026';

    private User $owner;

    private User $admin;

    private Boat $boat;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->setUpListings();
        $this->owner = User::factory()->owner()->create();
        $this->admin = User::factory()->admin()->create(['password' => self::PASSWORD]);
        $boat = $this->submittedListing($this->owner);
        $this->boat = app(ListingReviewService::class)->approve($boat, $this->admin, ['hourly_rate_cents' => 32500, 'captain_rate_cents' => 8500, 'commission_bp' => null, 'slug' => 'sea-ray-live', 'experiences' => []], 'Approved for the edits test.');
    }

    public function test_text_goes_live_and_specs_location_and_insurance_wait_for_the_team(): void
    {
        $this->actingAs($this->owner)->get("/list-your-boat/{$this->boat->ulid}")->assertOk(); // a live boat opens in the wizard
        $this->listingStep($this->owner, $this->boat, 'title', ['title' => 'Sea Ray with a new name', 'description' => 'Fresh description.'])->assertOk();
        $this->assertSame('Sea Ray with a new name', $this->boat->fresh()->title, 'text is live at once');

        $this->listingStep($this->owner, $this->boat, 'location', ['type' => 'Residence trailer', 'harbor' => '', 'street' => '1 E Pearson St', 'city' => 'Chicago', 'state' => 'IL', 'zip' => '60611'])->assertOk()
            ->assertJsonPath('data.location.type', 'Residence trailer')->assertJsonPath('data.pending', ['location']);
        $this->listingStep($this->owner, $this->boat, 'specs', ['passengers' => 10] + $this->listingSpecs())->assertOk();
        $this->assertSame(['Marina slip', 12], [$this->boat->fresh()->location_type, $this->boat->fresh()->max_guests], 'guests still see the approved details');
        Notification::assertNotSentTo($this->owner, ListingChangesApproved::class);

        $this->submitListing($this->owner, $this->boat)->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.changes_in_review', true);
        Notification::assertSentOnDemand(ListingChangesSubmitted::class);
        $this->actingAs($this->admin)->get('/admin/listings?status=edits')->assertOk()->assertSee('Sea Ray with a new name');
        $this->get("/admin/listings/{$this->boat->ulid}")->assertOk()->assertSee('Changes waiting for review')->assertSee('Residence trailer')->assertSee('Marina slip');

        $this->post("/admin/listings/{$this->boat->ulid}/edits/approve", ['dialog' => 'edits-approve', 'reason' => 'New home checked.', 'password' => self::PASSWORD])->assertRedirect();
        $boat = $this->boat->fresh();
        $this->assertSame(['Residence trailer', '1 E Pearson St', 10, null, null, BoatStatus::Published], [$boat->location_type, $boat->street, $boat->max_guests, $boat->pending_changes, $boat->changes_submitted_at, $boat->status]);
        $this->assertSame(['location', 'specs'], AuditLog::query()->where('action', 'listing.changes_approved')->sole()->after['steps']);
        Notification::assertSentTo($this->owner, ListingChangesApproved::class);
        $this->post("/admin/listings/{$this->boat->ulid}/edits/approve", ['dialog' => 'edits-approve', 'reason' => 'Approving the same edits twice.', 'password' => self::PASSWORD])->assertSessionHasErrorsIn('sensitive', ['action']);
    }

    public function test_declined_edits_are_dropped_and_a_new_certificate_waits_too(): void
    {
        $old = $this->boat->insurance->coi_media_id;
        $this->uploadCertificate($this->owner, $this->boat)->assertOk()->assertJsonPath('data.pending', ['certificate']);
        $this->assertSame($old, $this->boat->fresh()->insurance->coi_media_id, 'the checked certificate stays until approved');
        $this->submitListing($this->owner, $this->boat)->assertOk();

        $this->actingAs($this->admin)->post("/admin/listings/{$this->boat->ulid}/edits/decline", ['dialog' => 'edits-decline', 'reason' => 'Unreadable scan.', 'password' => self::PASSWORD, 'note' => 'The certificate is unreadable, please upload a clearer copy.'])->assertRedirect();
        $this->assertNull($this->boat->fresh()->pending_changes);
        $this->assertSame(1, Media::query()->where('collection', 'certificate')->count(), 'the new file is gone');
        Notification::assertSentTo($this->owner, ListingChangesDeclined::class);

        $this->uploadCertificate($this->owner, $this->boat)->assertOk();
        $this->submitListing($this->owner, $this->boat)->assertOk();
        app(ListingReviewService::class)->approveChanges($this->boat->fresh(), $this->admin, 'Clear copy, thanks.');
        $this->assertNotSame($old, $this->boat->fresh()->insurance->coi_media_id);
        $this->assertNull(Media::query()->find($old), 'the old certificate goes');
    }

    public function test_the_insurance_check_reminds_then_stops_bookings_until_a_new_policy_is_approved(): void
    {
        $insurance = $this->boat->insurance;
        $insurance->forceFill(['expires_on' => now(config('app.display_timezone'))->addDays(20)->toDateString()])->save();
        $this->artisan('listings:check-insurance')->assertSuccessful();
        $this->artisan('listings:check-insurance')->assertSuccessful();
        Notification::assertSentToTimes($this->owner, InsuranceExpiringSoon::class, 1);

        $insurance->forceFill(['expires_on' => now(config('app.display_timezone'))->subDay()->toDateString()])->save(); // a Chicago date, like the check
        $this->artisan('listings:check-insurance')->assertSuccessful();
        $boat = $this->boat->fresh();
        $this->assertSame([false, ListingReviewService::INSURANCE_EXPIRED, 'expired'], [$boat->booking_enabled, $boat->unavailable_reason, $boat->insurance->status]);
        Notification::assertSentTo($this->owner, InsuranceExpired::class);
        Notification::assertSentOnDemand(InsuranceExpired::class);
        $this->actingAs($this->owner)->get("/owner/boats/{$boat->ulid}/availability")->assertSee(ListingReviewService::INSURANCE_EXPIRED);

        $this->listingStep($this->owner, $boat, 'policy', ['expires' => now()->addYear()->toDateString()] + $this->policyAnswers())->assertOk();
        $this->submitListing($this->owner, $boat)->assertOk();
        app(ListingReviewService::class)->approveChanges($boat->fresh(), $this->admin, 'Renewed policy checked.');
        $boat->refresh();
        $this->assertSame([true, null, 'verified'], [$boat->booking_enabled, $boat->unavailable_reason, $boat->insurance->status]);
    }

    public function test_a_boat_in_review_or_rejected_cant_be_edited(): void
    {
        $this->boat->forceFill(['status' => BoatStatus::Suspended])->save();
        $this->listingStep($this->owner, $this->boat, 'title', ['title' => 'x', 'description' => 'y'])->assertNotFound();
        $this->actingAs($this->owner)->get("/owner/boats/{$this->boat->ulid}/pricing")->assertNotFound();
    }
}
