<?php

namespace Tests\Feature\Phase6;

use App\Enums\AddonUnit;
use App\Enums\BlockType;
use App\Enums\BoatStatus;
use App\Enums\CaptainSource;
use App\Models\Addon;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\BoatBlock;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\ListingChangesApproved;
use App\Notifications\ListingChangesSubmitted;
use App\Services\ListingReviewService;
use App\Services\PublicCatalog;
use App\Support\Listing\SuggestedPricing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 6.5 — Manage a boat (the owner's own live boat): availability live at once; durations & pricing (Suggested /
 * Custom, the owner captain's price per length) waiting for the team; the owner's own add-ons at the boat's
 * checkout; blocked days on the calendar; pause / unpause. Anyone else's boat — or a draft — is a 404.
 */
class ManageBoatTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Boat $boat;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-05-03 09:00:00', 'America/Chicago'));
        $this->owner = User::factory()->owner()->create();
        $this->boat = Boat::factory()->ownedBy($this->owner)->create([
            'status' => BoatStatus::Published, 'title' => 'Lake Breeze', 'length_ft' => 38, 'durations' => [2, 3, 4], 'min_hours' => 2,
            'hourly_rate_cents' => 32500, 'captain_source' => CaptainSource::Platform, 'max_guests' => 12,
        ]);
    }

    private function url(string $path = '', ?Boat $boat = null): string
    {
        return '/owner/boats/'.($boat ?? $this->boat)->ulid.$path;
    }

    /** @param  array<string, mixed>  $overrides */
    private function availability(array $overrides = []): TestResponse
    {
        $days = array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], ['on' => '0', 'start' => '08:00', 'end' => '18:00']);
        $days['sat'] = ['on' => '1', 'start' => '09:00', 'end' => '10:30'];

        return $this->actingAs($this->owner)->from($this->url('/availability'))
            ->put($this->url('/availability'), array_replace_recursive(['days' => $days, 'advance_notice' => '6h', 'allow' => 'yes', 'buffer' => '30m'], $overrides));
    }

    public function test_only_the_owners_live_boat_is_managed(): void
    {
        foreach (['/availability', '/pricing', '/addons'] as $page) {
            $this->actingAs($this->owner)->get($this->url($page))->assertOk()->assertSee('Lake Breeze')->assertSee('Durations &amp; pricing', false);
        }
        $draft = Boat::factory()->ownedBy($this->owner)->draft()->create();
        $this->get($this->url('/availability', $draft))->assertNotFound();
        $this->actingAs(User::factory()->owner()->create())->get($this->url('/pricing'))->assertNotFound();
        $this->actingAs(User::factory()->owner()->create())->put($this->url('/availability'), [])->assertNotFound();
        $this->actingAs(User::factory()->create())->get($this->url('/pricing'))->assertForbidden();
        $this->get('/owner/boats/'.Boat::factory()->create()->ulid.'/addons')->assertForbidden(); // still the customer
        auth()->logout();
        $this->get($this->url('/availability'))->assertRedirect('/login');

        $this->actingAs($this->owner)->get('/owner/boats')->assertSee($this->url('/availability'), false)->assertSee('Manage');
    }

    public function test_availability_is_live_at_once(): void
    {
        $this->availability()->assertRedirect($this->url('/availability'))->assertSessionHas('status');
        $boat = $this->boat->fresh();
        $this->assertSame([360, true, 30], [$boat->advance_notice_minutes, $boat->allow_multiple_bookings, $boat->buffer_minutes]);
        $this->assertSame(['09:00', '09:30', '10:00', '10:30'], $boat->availabilityRules()->where('weekday', 6)->value('start_times'));
        $this->assertFalse((bool) $boat->availabilityRules()->where('weekday', 1)->value('is_open'));
        $this->assertSame(1, AuditLog::query()->where('action', 'boat.availability_changed')->count());

        $this->availability(['days' => ['sat' => ['on' => '0']]])->assertSessionHasErrors(['days']);
        $this->availability(['days' => ['sat' => ['start' => '12:00', 'end' => '09:00']]])->assertSessionHasErrors(['days.sat']);
        $this->availability(['advance_notice' => '2h', 'allow' => 'yes', 'buffer' => null])->assertSessionHasErrors(['advance_notice', 'buffer']);
    }

    public function test_new_prices_wait_for_the_team(): void
    {
        $send = fn (array $data) => $this->actingAs($this->owner)->from($this->url('/pricing'))->put($this->url('/pricing'), array_replace(
            ['mode' => 'custom', 'durations' => [3, 4], 'min_hours' => 3, 'hourly' => '400', 'weekend_markup_bp' => 1000, 'cleaning_fee' => '50', 'prices' => ['3' => '1,200', '4' => '1500']], $data));

        $send(['prices' => ['3' => '', '4' => '1500']])->assertSessionHasErrors(['prices.3']);
        $send(['min_hours' => 2, 'hourly' => '5'])->assertSessionHasErrors(['min_hours', 'hourly']);
        $send([])->assertRedirect($this->url('/pricing'));

        $boat = $this->boat->fresh();
        $this->assertSame([32500, [2, 3, 4]], [$boat->hourly_rate_cents, $boat->durations], 'guests still see the old price');
        $this->assertNotNull($boat->changes_submitted_at);
        $this->assertSame(['packagePricing'], array_keys($boat->pending_changes));
        Notification::assertSentOnDemand(ListingChangesSubmitted::class);
        $this->get($this->url('/pricing'))->assertSee('These are the prices you sent to our team');

        app(ListingReviewService::class)->approveChanges($boat, User::factory()->admin()->create(), 'Prices checked for Chicago.');
        $boat->refresh();
        $this->assertSame(['custom', [3, 4], 3, 40000, 11000, 5000, [3 => 120000, 4 => 150000], null], [$boat->pricing_mode, $boat->durations, $boat->min_hours, $boat->hourly_rate_cents, $boat->weekend_multiplier_bp, $boat->cleaning_fee_cents, $boat->duration_prices, $boat->pending_changes]);
        Notification::assertSentTo($this->owner, ListingChangesApproved::class);

        // Suggested: our table's prices, whatever was typed; the owner's captain gets their own price per length
        $boat->forceFill(['captain_source' => CaptainSource::Owner])->save();
        $send(['mode' => 'suggested', 'prices' => ['3' => '1'], 'captain_prices' => ['3' => '250', '4' => '']])->assertRedirect();
        app(ListingReviewService::class)->approveChanges($boat->fresh(), User::factory()->admin()->create(), 'Suggested prices are fine.');
        $boat->refresh();
        $hourly = SuggestedPricing::hourlyCents(38);
        $this->assertSame(['suggested', $hourly, [3 => $hourly * 3, 4 => $hourly * 4], [3 => 25000]], [$boat->pricing_mode, $boat->hourly_rate_cents, $boat->duration_prices, $boat->captain_prices]);
    }

    public function test_owner_addons_are_offered_at_this_boats_checkout_only(): void
    {
        $add = fn (array $data) => $this->actingAs($this->owner)->from($this->url('/addons'))->post($this->url('/addons'), array_replace(
            ['type' => 'water_toys', 'name' => 'Jet ski', 'description' => 'A two-seat jet ski.', 'price' => '150', 'unit' => 'per_hour', 'max_quantity' => 2, 'is_active' => '1'], $data));

        $add(['type' => 'drugs', 'name' => '<b>x</b>', 'unit' => 'per_week', 'price' => 'free', 'max_quantity' => 0])->assertSessionHasErrors(['type', 'name', 'unit', 'price', 'max_quantity']);
        $add([])->assertRedirect($this->url('/addons'));
        $addon = Addon::query()->sole();
        $this->assertSame([$this->boat->id, AddonUnit::PerHour, 15000, 2, 'waves'], [$addon->boat_id, $addon->unit, $addon->price_cents, $addon->max_quantity, $addon->icon]);
        $this->assertStringStartsWith('own-', $addon->slug);

        $catalog = app(PublicCatalog::class);
        $this->assertNotContains($addon->slug, $catalog->addons()->pluck('slug')->all(), 'not a platform add-on');
        $this->assertSame([$addon->slug], collect($catalog->yacht($this->boat->slug)->own_addons)->pluck('slug')->all());
        $this->get($this->url('/addons'))->assertSee('Jet ski')->assertSee('$150 per hour · up to 2');

        $this->actingAs($this->owner)->put($this->url('/addons/'.$addon->slug), ['type' => 'water_toys', 'name' => 'Jet ski', 'price' => '175', 'unit' => 'per_hour', 'max_quantity' => 3, 'is_active' => '0'])->assertRedirect();
        $this->assertSame([17500, 3, false], [$addon->fresh()->price_cents, $addon->fresh()->max_quantity, $addon->fresh()->is_active]);
        $other = Boat::factory()->ownedBy($intruder = User::factory()->owner()->create())->create(['status' => BoatStatus::Published]);
        $this->actingAs($intruder)->put($this->url('/addons/'.$addon->slug, $other), ['type' => 'other', 'name' => 'x', 'price' => '1', 'unit' => 'flat', 'max_quantity' => 1])->assertNotFound();
        $this->actingAs($intruder)->delete($this->url('/addons/'.$addon->slug))->assertNotFound();

        $this->actingAs($this->owner)->delete($this->url('/addons/'.$addon->slug))->assertRedirect();
        $this->assertSoftDeleted($addon);
        $this->assertSame(['boat.addon_added', 'boat.addon_changed', 'boat.addon_removed'], AuditLog::query()->where('action', 'like', 'boat.addon_%')->orderBy('id')->pluck('action')->all());
    }

    public function test_blocking_days_on_the_calendar(): void
    {
        $block = fn (string $date, ?Boat $boat = null) => $this->actingAs($this->owner)->postJson($this->url('/blocks', $boat), ['date' => $date, 'reason' => 'Family day']);

        $made = $block('2027-05-10')->assertCreated()->assertJsonPath('data.date', '2027-05-10')->assertJsonPath('data.removable', true);
        $saved = BoatBlock::query()->sole();
        $this->assertSame([BlockType::OwnerBlock, '2027-05-10 00:00', '2027-05-11 00:00'], [$saved->type, $saved->starts_at->setTimezone('America/Chicago')->format('Y-m-d H:i'), $saved->ends_at->setTimezone('America/Chicago')->format('Y-m-d H:i')]);
        $block('2027-05-10')->assertUnprocessable()->assertJsonValidationErrors(['date']); // blocked already
        $block('2027-05-01')->assertJsonValidationErrors(['date']); // the past
        Booking::factory()->at(CarbonImmutable::parse('2027-05-12 12:00', 'America/Chicago')->utc())->create(['boat_id' => $this->boat->id]);
        $block('2027-05-12')->assertJsonValidationErrors(['date']); // a trip that day
        $this->get('/owner/calendar?boat='.$this->boat->ulid)->assertOk()->assertSee('2027-05-10')->assertSee($made->json('data.id'));

        $team = BoatBlock::query()->create(['starts_at' => CarbonImmutable::parse('2027-05-20 00:00', 'America/Chicago')->utc(), 'ends_at' => CarbonImmutable::parse('2027-05-21 00:00', 'America/Chicago')->utc(), 'type' => BlockType::Maintenance]);
        $team->boat()->associate($this->boat)->save();
        $this->deleteJson($this->url('/blocks/'.$team->ulid))->assertJsonValidationErrors(['block']);
        $this->actingAs(User::factory()->owner()->create())->deleteJson($this->url('/blocks/'.$saved->ulid))->assertNotFound();
        $this->actingAs($this->owner)->deleteJson($this->url('/blocks/'.$saved->ulid))->assertOk();
        $this->assertModelMissing($saved);
    }

    public function test_pause_and_unpause(): void
    {
        $this->actingAs($this->owner)->post($this->url('/status'), ['action' => 'pause'])->assertRedirect()->assertSessionHas('status');
        $this->assertSame(BoatStatus::Paused, $this->boat->fresh()->status);
        PublicCatalog::flush();
        $this->app->forgetInstance(PublicCatalog::class);
        $this->assertNull(app(PublicCatalog::class)->yacht($this->boat->slug), 'off the site');
        $this->post($this->url('/status'), ['action' => 'pause'])->assertSessionHasErrors(['action']);
        $this->get('/owner/boats')->assertSee('Paused');

        $this->post($this->url('/status'), ['action' => 'unpause'])->assertRedirect();
        $this->assertSame(BoatStatus::Published, $this->boat->fresh()->status);
        $this->assertSame(['listing.paused', 'listing.unpaused'], AuditLog::query()->where('action', 'like', 'listing.%')->orderBy('id')->pluck('action')->all());
        $this->post($this->url('/status'), ['action' => 'delete'])->assertSessionHasErrors(['action']);
    }

    public function test_manage_endpoints_are_rate_limited(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->actingAs($this->owner)->postJson($this->url('/blocks'), ['date' => 'nope']);
        }
        $this->postJson($this->url('/blocks'), ['date' => '2027-06-01'])->assertTooManyRequests();
    }
}
