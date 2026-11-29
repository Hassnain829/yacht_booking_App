<?php

namespace Tests\Feature\Phase6;

use App\Enums\BoatOwnership;
use App\Enums\BoatStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\Harbor;
use App\Models\OwnerProfile;
use App\Models\User;
use App\Services\PublicCatalog;
use App\Support\Listing\EarningsEstimate;
use Carbon\CarbonImmutable;
use Database\Seeders\ChicagoHarborsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 6.1 — List your boat: the public start page (harbor, year, make, model, length → a rule-based earnings
 * estimate; guests log in or sign up there and come back to their answers), "Get started" (the customer becomes an
 * owner with a profile, the boat is created as an owner draft) and My boats with the owner's real listings.
 */
class ListingStartTest extends TestCase
{
    use RefreshDatabase;

    private Harbor $harbor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-29 10:00:00', 'America/Chicago'));
        $this->harbor = Harbor::factory()->create(['slug' => 'dusable', 'name' => 'DuSable Harbor', 'area' => 'Downtown']);
    }

    /** @param  array<string, mixed>  $overrides  @return array<string, mixed> */
    private function answers(array $overrides = []): array
    {
        return array_merge(['harbor' => 'dusable', 'year' => 2020, 'make' => 'Sea Ray', 'make_other' => '', 'model' => '340 Sundancer', 'length_ft' => 38, 'idempotency_key' => (string) Str::uuid()], $overrides);
    }

    private function start(User $user, array $overrides = []): TestResponse
    {
        return $this->actingAs($user)->post('/list-your-boat', $this->answers($overrides));
    }

    public function test_the_start_page_is_public_and_a_guest_comes_back_to_their_answers(): void
    {
        $this->get('/list-your-boat')->assertOk()->assertSee('Tell us a little about your boat')->assertSee('DuSable Harbor (Downtown)')->assertSee('Sea Ray')
            ->assertSee('Continue')->assertSee('id="auth-dialog"', false)->assertDontSee('data-open-on-load', false); // the log in dialog waits for the answers

        $url = '/list-your-boat?'.http_build_query(['harbor' => 'dusable', 'year' => 2020, 'make' => 'Sea Ray', 'model' => '340 Sundancer', 'length_ft' => 38]);
        $page = $this->get($url)->assertOk()->assertSee('data-open-on-load', false)->assertSee('Log in or create a free account')->assertSee('2020 Sea Ray 340 Sundancer')
            ->assertSee('Log in and continue')->assertSee('Create account and continue')->assertSee('value="340 Sundancer"', false)
            ->assertSee(money(EarningsEstimate::monthlyCents(38, 2020, 2000), 'never'));
        $this->assertStringStartsWith(url('/list-your-boat?'), (string) session('url.intended'), 'back here after logging in');
        $this->assertStringContainsString('model=340%20Sundancer', (string) session('url.intended'));
        $this->assertStringNotContainsString('idempotency_key', $page->getContent(), 'a guest can\'t start yet');
    }

    public function test_owners_pick_from_every_chicago_harbor_and_the_site_lists_harbors_with_boats(): void
    {
        $this->seed(ChicagoHarborsSeeder::class);
        Harbor::factory()->create(['slug' => 'navypier', 'name' => 'Navy Pier', 'owners_can_list' => false]);
        Harbor::factory()->create(['slug' => 'old-dock', 'name' => 'Old Dock', 'is_active' => false]);
        $this->assertSame(10, Harbor::query()->forListings()->count(), 'the ten Park District harbors (DuSable was there already)');
        $this->assertSame('Downtown', Harbor::query()->where('slug', 'dusable')->value('area'), 'the seeder never changes a harbor the admin has');

        $page = $this->get('/list-your-boat')->assertOk()->assertSeeInOrder(['31st Street Harbor (Bronzeville)', '59th Street Harbor', 'Belmont Harbor (Lakeview)', 'DuSable Harbor (Downtown)', 'Jackson Park Inner Harbor', 'Jackson Park Outer Harbor', 'Monroe Harbor', 'Montrose Harbor (Uptown)', 'Another marina']);
        $page->assertDontSee('Navy Pier')->assertDontSee('Old Dock');
        $this->start(User::factory()->owner()->create(), ['harbor' => 'navypier'])->assertSessionHasErrors(['harbor']);

        $this->start($owner = User::factory()->owner()->create(), ['harbor' => 'montrose'])->assertRedirect();
        $this->assertSame(['Montrose Harbor', Harbor::query()->where('slug', 'montrose')->value('id')], [Boat::query()->sole()->marina_name, Boat::query()->sole()->harbor_id]);

        // The public site lists a harbor once it has a boat on the site (owner drafts don't count).
        $this->assertSame([], app(PublicCatalog::class)->harbors()->pluck('slug')->all());
        Boat::factory()->create(['harbor_id' => Harbor::query()->where('slug', 'belmont')->value('id')]);
        PublicCatalog::flush();
        $this->app->forgetInstance(PublicCatalog::class);
        $this->assertSame(['belmont'], app(PublicCatalog::class)->harbors()->pluck('slug')->all());

        $this->seed(ChicagoHarborsSeeder::class);
        $this->assertSame(12, Harbor::query()->count(), 'running it again adds nothing');
    }

    public function test_after_signing_in_or_confirming_the_email_the_owner_is_back_to_their_answers(): void
    {
        $url = '/list-your-boat?'.http_build_query(['harbor' => 'dusable', 'year' => 2020, 'make' => 'Sea Ray', 'model' => '340 Sundancer', 'length_ft' => 38]);
        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->get($url)->assertOk()->assertSee('Please confirm')->assertDontSee('id="auth-dialog"', false);
        $this->assertStringContainsString('model=340%20Sundancer', (string) session('url.intended'), 'the email link brings them back here');

        session()->forget('url.intended');
        $this->actingAs(User::factory()->create())->get($url)->assertOk()->assertSee('Your answers are kept')->assertSee('Get started');
        $this->assertNull(session('url.intended'));
    }

    public function test_get_started_makes_the_customer_an_owner_and_creates_a_draft(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/list-your-boat')->assertSee('Get started');

        $response = $this->start($customer);
        $boat = Boat::query()->sole();
        $response->assertRedirect(route('listing.edit', $boat));
        $this->assertSame([BoatOwnership::Owner, BoatStatus::Draft, $customer->id, '2020 Sea Ray 340 Sundancer', 2020, 'Sea Ray', '340 Sundancer', 38, $this->harbor->id, 'DuSable Harbor', 'intro', false],
            [$boat->ownership, $boat->status, $boat->owner_id, $boat->title, $boat->year, $boat->make, $boat->model, $boat->length_ft, $boat->harbor_id, $boat->marina_name, $boat->wizard_step, $boat->renter_operated_allowed]);
        $this->assertStringStartsWith('draft-', $boat->slug);
        $this->assertSame(Role::Owner, $customer->fresh()->role);
        $this->assertNotNull(OwnerProfile::query()->where('user_id', $customer->id)->first());
        $this->assertSame(['boat.listing_started'], AuditLog::query()->where('action', 'like', 'boat.%')->pluck('action')->all());
        $this->assertFalse($boat->status->isListed(), 'a draft is not on the site');

        $this->actingAs($customer->fresh())->get('/owner/boats')->assertOk()->assertSee('2020 Sea Ray 340 Sundancer')->assertSee('In progress')->assertSee('Next up: Getting started')
            ->assertSee(route('listing.edit', $boat), false)->assertSee(route('listing.destroy', $boat), false);
        $this->get('/list-your-boat')->assertSee('Continue where you left off')->assertSee(route('listing.edit', $boat), false);
    }

    public function test_other_makes_and_harbors_and_bad_answers(): void
    {
        $owner = User::factory()->owner()->create();
        $this->start($owner, ['harbor' => 'other', 'make' => 'Other', 'make_other' => 'Lake Craft'])->assertRedirect();
        $boat = Boat::query()->sole();
        $this->assertSame(['Lake Craft', null, null], [$boat->make, $boat->harbor_id, $boat->marina_name]);

        $this->start($owner, ['harbor' => 'nowhere', 'year' => 1800, 'make' => 'Boaty', 'model' => '<b>x</b>', 'length_ft' => 2])->assertSessionHasErrors(['harbor', 'year', 'make', 'model', 'length_ft']);
        $this->start($owner, ['make' => 'Other', 'make_other' => ''])->assertSessionHasErrors(['make_other']);
        $this->actingAs($owner)->postJson('/list-your-boat', $this->answers(['idempotency_key' => null]))->assertStatus(400);
        $this->assertSame(1, Boat::query()->count());
    }

    public function test_only_verified_customers_and_owners_can_start_and_only_a_few_drafts(): void
    {
        $this->post('/list-your-boat', $this->answers())->assertRedirect('/login');
        $this->start(User::factory()->unverified()->create())->assertRedirect(route('verification.notice'));
        $this->start(User::factory()->admin()->create())->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/list-your-boat')->assertOk()->assertSee('House boats are added in');
        $this->actingAs(User::factory()->unverified()->create())->get('/list-your-boat')->assertOk()->assertSee('Please confirm')->assertDontSee('Get started');

        $owner = User::factory()->owner()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->start($owner)->assertRedirect();
        }
        $this->start($owner)->assertSessionHasErrors(['harbor' => 'You already have 5 unfinished listings. Finish or delete one in My boats first.']);
        $this->assertSame(5, Boat::query()->count());
    }

    public function test_the_same_get_started_twice_makes_one_draft(): void
    {
        $owner = User::factory()->owner()->create();
        $key = (string) Str::uuid();
        $this->start($owner, ['idempotency_key' => $key])->assertRedirect();
        $this->start($owner, ['idempotency_key' => $key])->assertRedirect()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, Boat::query()->count());
    }

    public function test_the_estimate_follows_length_age_and_commission(): void
    {
        $this->assertSame(686400, EarningsEstimate::monthlyCents(38, 2020, 2000), '$325/h × 24 h, +10% (built in the last 10 years), less 20%');
        $this->assertSame(624000, EarningsEstimate::monthlyCents(38, 2010, 2000));
        $this->assertSame(288000, EarningsEstimate::monthlyCents(20, null, 2000));
        $this->assertSame(1920000, EarningsEstimate::monthlyCents(500, null, 2000), 'longer than the table: the last row');
        $this->assertNull(EarningsEstimate::monthlyCents(null, 2020, 2000));
    }
}
