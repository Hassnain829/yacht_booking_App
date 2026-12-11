<?php

namespace Tests\Feature\Phase7;

use App\Models\Boat;
use App\Models\Media;
use App\Models\User;
use App\Notifications\ListingChangesSubmitted;
use App\Services\ListingReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesListings;
use Tests\TestCase;

/**
 * D25 (2026-12-09, built with 7.1) — photo changes on a live boat wait for the team like the price: new photos are
 * kept apart (never on the site), removals and a new cover are staged; the admin sees them in Edits to review and
 * approves (they go live) or declines (the new photos are deleted). The admin's own Admin → Boats editing is
 * unchanged.
 */
class LivePhotoReviewTest extends TestCase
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
        $this->boat = app(ListingReviewService::class)->approve($boat, $this->admin, ['hourly_rate_cents' => 32500, 'captain_rate_cents' => 8500, 'commission_bp' => null, 'slug' => 'sea-ray-photos', 'experiences' => []], 'Approved for the photo test.');
    }

    private function upload(int $count = 1, ?Boat $boat = null, ?User $as = null): TestResponse
    {
        $boat ??= $this->boat;

        return $this->actingAs($as ?? $this->owner)->post("/list-your-boat/{$boat->ulid}/photos", ['photos' => array_map(fn (int $i) => UploadedFile::fake()->image("n{$i}.jpg", 1200, 800), range(1, $count))], ['Accept' => 'application/json']);
    }

    /** @return list<string> the boat's photos on the site, in order */
    private function livePhotos(): array
    {
        return $this->boat->photos()->pluck('uuid')->all();
    }

    public function test_photo_changes_wait_for_the_team_and_go_live_when_approved(): void
    {
        $live = $this->livePhotos();
        $this->assertCount(4, $live);

        $photos = $this->upload(2)->assertOk()->json('data.photos');
        $this->assertCount(6, $photos);
        $this->assertSame([false, false, false, false, true, true], array_column($photos, 'pending'));
        $this->assertSame($live, $this->livePhotos(), 'guests still see the approved photos');
        $this->assertSame(2, Media::query()->where('collection', 'photos_pending')->count());
        $new = $photos[4]['id'];

        $this->actingAs($this->owner)->patchJson("/list-your-boat/{$this->boat->ulid}/photos/{$new}")->assertOk()->assertJsonPath('data.photos.0.id', $new);
        $this->actingAs($this->owner)->deleteJson("/list-your-boat/{$this->boat->ulid}/photos/{$live[1]}")->assertOk()->assertJsonPath('data.pending', ['photos']);
        $this->assertSame($live, $this->livePhotos(), 'the removal waits too');
        $this->assertNotNull(Media::query()->where('uuid', $live[1])->first());

        $this->submitListing($this->owner, $this->boat)->assertOk();
        Notification::assertSentOnDemand(ListingChangesSubmitted::class);
        $this->actingAs($this->admin)->get("/admin/listings/{$this->boat->ulid}")->assertOk()->assertSee('New photos')->assertSee('To remove')->assertSee('New cover');

        $this->actingAs($this->admin)->post("/admin/listings/{$this->boat->ulid}/edits/approve", ['dialog' => 'edits-approve', 'reason' => 'Photos look good.', 'password' => self::PASSWORD])->assertRedirect();
        $after = $this->livePhotos();
        $this->assertCount(5, $after);
        $this->assertSame($new, $after[0], 'the new cover is first');
        $this->assertNotContains($live[1], $after);
        $this->assertNull(Media::query()->where('uuid', $live[1])->first());
        $this->assertSame(0, Media::query()->where('collection', 'photos_pending')->count());
        $this->assertNull($this->boat->fresh()->pending_changes);
    }

    public function test_declined_photos_are_deleted_and_the_site_keeps_its_photos(): void
    {
        $live = $this->livePhotos();
        $this->upload()->assertOk();
        $this->actingAs($this->owner)->deleteJson("/list-your-boat/{$this->boat->ulid}/photos/{$live[0]}")->assertOk();
        $this->submitListing($this->owner, $this->boat)->assertOk();

        $this->actingAs($this->admin)->post("/admin/listings/{$this->boat->ulid}/edits/decline", ['dialog' => 'edits-decline', 'reason' => 'Logo on photo.', 'password' => self::PASSWORD, 'note' => 'The new photo shows a phone number, please upload another one.'])->assertRedirect();
        $this->assertSame($live, $this->livePhotos());
        $this->assertSame(0, Media::query()->where('collection', 'photos_pending')->count());
        $this->assertNull($this->boat->fresh()->pending_changes);
    }

    public function test_a_new_photo_removed_before_review_goes_at_once_and_the_minimum_is_kept(): void
    {
        $new = $this->upload()->assertOk()->json('data.photos.4.id');
        $this->actingAs($this->owner)->deleteJson("/list-your-boat/{$this->boat->ulid}/photos/{$new}")->assertOk()->assertJsonCount(4, 'data.photos');
        $this->assertSame(0, Media::query()->where('collection', 'photos_pending')->count());
        $this->assertNull($this->boat->fresh()->pending_changes, 'nothing left to review');

        $this->actingAs($this->owner)->deleteJson("/list-your-boat/{$this->boat->ulid}/photos/{$this->livePhotos()[0]}")
            ->assertUnprocessable()->assertJsonValidationErrors('photos');
    }

    public function test_another_owners_photos_and_boat_stay_out_of_reach(): void
    {
        $other = User::factory()->owner()->create();
        $this->upload(as: $other)->assertNotFound();
        $pending = $this->upload()->assertOk()->json('data.photos.4.id');

        $theirs = $this->startListing($other);
        $this->actingAs($other)->deleteJson("/list-your-boat/{$theirs->ulid}/photos/{$pending}")->assertNotFound();
        $this->actingAs($other)->patchJson("/list-your-boat/{$theirs->ulid}/photos/{$this->livePhotos()[0]}")->assertNotFound();
        $this->assertSame(1, Media::query()->where('collection', 'photos_pending')->count());
    }
}
