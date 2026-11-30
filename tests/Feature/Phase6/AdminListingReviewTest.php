<?php

namespace Tests\Feature\Phase6;

use App\Enums\BoatStatus;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\Experience;
use App\Models\User;
use App\Notifications\ListingApproved;
use App\Notifications\ListingChangesRequested;
use App\Notifications\ListingRejected;
use App\Services\PublicCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesListings;
use Tests\TestCase;

/**
 * Phase 6.4 — the admin's listing review: the real queue (waiting, changes requested, drafts, rejected) and one
 * listing's page with every detail, the certificate and the checklist; Approve & publish (price, captain rate,
 * commission, experiences, address confirmed), Request changes and Reject — sensitive actions (reason + password +
 * audit log), each emailed to the owner.
 */
class AdminListingReviewTest extends TestCase
{
    use MakesListings, RefreshDatabase;

    private const PASSWORD = 'Local-Test-2026';

    private User $admin;

    private User $owner;

    private Boat $boat;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->setUpListings();
        $this->admin = User::factory()->admin()->create(['password' => self::PASSWORD]);
        $this->owner = User::factory()->owner()->create(['first_name' => 'Marcus', 'last_name' => 'Reed']);
        $this->boat = $this->submittedListing($this->owner);
        Experience::factory()->create(['slug' => 'sunset', 'name' => 'Sunset Cruise']);
    }

    /** @param  array<string, mixed>  $data */
    private function act(string $action, array $data, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->from("/admin/listings/{$this->boat->ulid}")->post("/admin/listings/{$this->boat->ulid}/{$action}", $data);
    }

    /** @return array<string, mixed> */
    private function approval(array $overrides = []): array
    {
        return array_merge(['dialog' => 'listing-approve', 'reason' => 'Photos, COI and price checked.', 'password' => self::PASSWORD, 'hourly_rate' => '350', 'captain_rate' => '85',
            'commission' => '18', 'slug' => 'sunset-sea-ray', 'experiences' => ['sunset']], $overrides);
    }

    public function test_the_queue_and_the_review_page(): void
    {
        $draft = $this->startListing(User::factory()->owner()->create());
        $draft->forceFill(['title' => 'Unfinished Bayliner'])->save();
        $this->actingAs($this->admin)->get('/admin/listings')->assertOk()->assertSee('Sunset-ready Sea Ray in DuSable')->assertSee('Marcus Reed')->assertSee('Recreational insurance')->assertDontSee($draft->title);
        $this->get('/admin/listings?status=drafts')->assertOk()->assertSee($draft->title)->assertDontSee('Sunset-ready Sea Ray in DuSable');
        $this->get('/admin/listings?q=nothing-like-this')->assertOk()->assertSee('No listings match your search.');
        $this->get('/admin/listings?status=<script>')->assertOk()->assertSee('Sunset-ready Sea Ray in DuSable'); // unknown tab → the default

        $this->get("/admin/listings/{$this->boat->ulid}")->assertOk()
            ->assertSee('Lakeshore Marine')->assertSee('LM-12345')->assertSee(route('files.show', $this->boat->insurance->certificate), false)
            ->assertSee('Review checklist')->assertSee('Approve and publish')->assertSee('(312) 555-0100')->assertSee('B-12')->assertSee('$325')
            ->assertSee('Submitted');
        $this->get('/admin/listings/'.Boat::factory()->create()->ulid)->assertNotFound(); // a house boat has no review
        $this->get('/admin/listings/not-a-ulid')->assertNotFound();

        $this->actingAs($this->owner)->get('/admin/listings')->assertForbidden();
        $this->actingAs(User::factory()->create())->get("/admin/listings/{$this->boat->ulid}")->assertForbidden();
        auth()->logout();
        $this->get('/admin/listings')->assertRedirect('/login');
    }

    public function test_approve_and_publish_with_the_confirmed_details(): void
    {
        $this->act('approve', $this->approval(['password' => 'wrong-password', 'slug' => 'Bad Slug', 'hourly_rate' => '5', 'experiences' => ['nope']]))
            ->assertSessionHasErrorsIn('sensitive', ['password', 'slug', 'hourly_rate', 'experiences.0']);
        $this->act('approve', $this->approval(['reason' => '', 'slug' => 'draft-x']))->assertSessionHasErrorsIn('sensitive', ['reason', 'slug']);
        $this->assertSame(BoatStatus::PendingReview, $this->boat->fresh()->status);

        $this->act('approve', $this->approval())->assertRedirect("/admin/listings/{$this->boat->ulid}")->assertSessionHas('status');
        $boat = $this->boat->fresh(['experiences', 'insurance', 'owner.ownerProfile']);
        $this->assertSame([BoatStatus::Published, 'sunset-sea-ray', 35000, 8500, true, 'verified', 1800, ['sunset']],
            [$boat->status, $boat->slug, $boat->hourly_rate_cents, $boat->captain_rate_cents, $boat->booking_enabled, $boat->insurance->status, $boat->owner->ownerProfile->commission_bp, $boat->experiences->pluck('slug')->all()]);
        $this->assertNotNull($boat->published_at);
        $audit = AuditLog::query()->where('action', 'listing.approved')->sole();
        $this->assertSame(['Photos, COI and price checked.', 'pending_review', 'published', 32500], [$audit->reason, $audit->before['status'], $audit->after['status'], $audit->before['hourly_rate_cents']]);
        Notification::assertSentTo($this->owner, ListingApproved::class);

        PublicCatalog::flush();
        $this->app->forgetInstance(PublicCatalog::class);
        $this->assertNotNull(app(PublicCatalog::class)->yacht('sunset-sea-ray'), 'on the site');
        $this->get('/yachts/sunset-sea-ray')->assertOk()->assertSee('Sunset-ready Sea Ray in DuSable');

        $this->act('approve', $this->approval())->assertSessionHasErrorsIn('sensitive', ['action']); // only once
        $this->actingAs($this->owner)->get('/owner/boats')->assertSee('Live on the site');
    }

    public function test_approval_waits_for_a_complete_listing(): void
    {
        $this->boat->insurance->forceFill(['expires_on' => now()->subDay()])->save();
        $this->act('approve', $this->approval())->assertSessionHasErrorsIn('sensitive', ['action']);
        $this->assertSame(BoatStatus::PendingReview, $this->boat->fresh()->status);
        Notification::assertNotSentTo($this->owner, ListingApproved::class);
    }

    public function test_changes_requested_go_back_to_the_owner_who_submits_again(): void
    {
        $this->act('changes', ['dialog' => 'listing-changes', 'reason' => 'Cover photo is blurry.', 'password' => self::PASSWORD, 'note' => 'short'])->assertSessionHasErrorsIn('sensitive', ['note']);
        $this->act('changes', ['dialog' => 'listing-changes', 'reason' => 'Cover photo is blurry.', 'password' => self::PASSWORD, 'note' => 'Please add a sharper cover photo of the whole boat.'])->assertRedirect();
        $this->assertSame([BoatStatus::ChangesRequested, 'Please add a sharper cover photo of the whole boat.'], [$this->boat->fresh()->status, $this->boat->fresh()->review_notes]);
        Notification::assertSentTo($this->owner, ListingChangesRequested::class);

        $this->actingAs($this->owner)->get('/owner/boats')->assertSee('Our team asked for changes:')->assertSee('sharper cover photo')->assertSee('Edit listing');
        $this->listingStep($this->owner, $this->boat, 'title', ['title' => 'Sunset-ready Sea Ray, new photos', 'description' => 'Two decks.'])->assertOk();
        $this->submitListing($this->owner, $this->boat)->assertOk();
        $this->assertSame(BoatStatus::PendingReview, $this->boat->fresh()->status);
        $this->act('changes', ['dialog' => 'listing-changes', 'reason' => 'Twice?', 'password' => self::PASSWORD, 'note' => 'This should work again fine.'])->assertRedirect();
        $this->assertSame(2, AuditLog::query()->where('action', 'listing.submitted')->count());
    }

    public function test_reject_tells_the_owner_and_the_listing_stays_off_the_site(): void
    {
        $this->act('reject', ['dialog' => 'listing-reject', 'reason' => 'Boat is a houseboat.', 'note' => 'We only list boats with a USCG capacity plate for charters.'])
            ->assertSessionHasErrorsIn('sensitive', ['password']); // the password, unless confirmed in the last 3 hours
        $this->act('reject', ['dialog' => 'listing-reject', 'reason' => 'Boat is a houseboat.', 'password' => self::PASSWORD, 'note' => 'We only list boats with a USCG capacity plate for charters.'])->assertRedirect();
        $this->assertSame(BoatStatus::Rejected, $this->boat->fresh()->status);
        Notification::assertSentTo($this->owner, ListingRejected::class);
        $this->assertSame(1, AuditLog::query()->where('action', 'listing.rejected')->where('reason', 'Boat is a houseboat.')->count());

        $this->actingAs($this->owner)->get('/owner/boats')->assertSee("We can't list this boat:", false)->assertDontSee('Edit listing');
        $this->listingStep($this->owner, $this->boat, 'title', ['title' => 'x', 'description' => 'y'])->assertNotFound();
        $this->actingAs($this->admin)->get("/admin/listings/{$this->boat->ulid}")->assertSee('Rejected')->assertDontSee('data-open-modal="listing-approve"', false);
    }

    public function test_only_admins_act_and_the_limiter_holds(): void
    {
        $this->act('approve', $this->approval(), $this->owner)->assertForbidden();
        $this->actingAs($this->owner)->post("/admin/listings/{$this->boat->ulid}/reject", ['note' => 'x'])->assertForbidden();
        $house = Boat::factory()->create();
        $this->actingAs($this->admin)->post("/admin/listings/{$house->ulid}/approve", $this->approval())->assertNotFound();

        for ($i = 0; $i < 10; $i++) {
            $this->act('reject', ['dialog' => 'listing-reject', 'reason' => 'x', 'password' => self::PASSWORD]);
        }
        $this->act('reject', ['dialog' => 'listing-reject', 'reason' => 'x', 'password' => self::PASSWORD])->assertTooManyRequests();
        $this->assertSame(BoatStatus::PendingReview, $this->boat->fresh()->status);
    }
}
