<?php

namespace Tests\Feature\Phase8;

use App\Enums\BookingStatus;
use App\Enums\CaptainAssignedVia;
use App\Enums\CaptainOfferStatus;
use App\Enums\CaptainSource;
use App\Enums\LicenseType;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\Captain;
use App\Models\CaptainTripOffer;
use App\Models\CaptainUnavailability;
use App\Models\User;
use App\Notifications\CaptainTeamAlert;
use App\Notifications\TripAssigned;
use App\Notifications\TripOfferClosed;
use App\Notifications\TripOffered;
use App\Notifications\TripUnassigned;
use App\Services\CaptainEligibility;
use App\Services\CaptainOfferService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Phase 8.2 (PLAN §7.8) — trip offers (the first captain to accept gets the trip), eligibility (account, license date,
 * guests, overlap + turnaround, days off), direct assignment + acknowledge + reminder, giving a trip back (R12), the
 * team removing a captain, offers expiring, captain isolation (404) and no guest contact data for captains (R6).
 */
class TripOfferTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Booking $trip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $this->trip = $this->booking(CarbonImmutable::now()->addDays(10)->setTime(23, 0));
    }

    private function booking(CarbonImmutable $startsAt, int $hours = 3, int $guests = 6): Booking
    {
        return Booking::factory()->at($startsAt, $hours)->create([
            'guests' => $guests,
            'contact_first_name' => 'Gina',
            'contact_last_name' => 'Linetti',
            'contact_email' => 'gina.secret@example.com',
            'contact_phone' => '(312) 555-0777',
            'customer_notes' => 'Private note from the guest',
            'captain_notes' => 'Birthday group, cake on board.',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function captain(array $attributes = []): Captain
    {
        return Captain::factory()->withAccount()->create($attributes + ['pay_rate_cents' => 5000]);
    }

    private function offers(): CaptainOfferService
    {
        return app(CaptainOfferService::class);
    }

    /** @param  list<string>|null  $captains */
    private function requestOffers(?array $captains = null, int $hours = 24): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.bookings.captain.request', $this->trip->reference), array_filter([
            'who' => $captains === null ? 'all' : 'selected',
            'captains' => $captains,
            'hours' => $hours,
        ], fn ($value) => $value !== null));
    }

    public function test_eligibility_checks_the_account_license_guests_overlap_and_days_off(): void
    {
        $eligibility = app(CaptainEligibility::class);
        $ok = $this->captain();
        $this->assertNull($eligibility->problem($ok, $this->trip));
        $this->assertSame(15000, $eligibility->payFor($ok, $this->trip));

        $this->assertSame('No login yet: send an invite', $eligibility->problem(Captain::factory()->create(), $this->trip));
        $this->assertSame('Application waiting for review', $eligibility->problem(Captain::factory()->withAccount()->pending()->create(), $this->trip));
        $this->assertSame('Switched off', $eligibility->problem($this->captain(['is_active' => false]), $this->trip));
        $suspended = $this->captain();
        $suspended->user->forceFill(['status' => 'suspended'])->save();
        $this->assertSame('Account suspended', $eligibility->problem($suspended->refresh(), $this->trip));

        $tripDay = $this->trip->starts_at->setTimezone(config('app.display_timezone'))->toDateString();
        $this->assertNull($eligibility->problem($this->captain(['license_expires_on' => $tripDay]), $this->trip), 'valid through the trip day (Chicago)');
        $this->assertSame('License expires before the trip', $eligibility->problem($this->captain(['license_expires_on' => CarbonImmutable::parse($tripDay)->subDay()->toDateString()]), $this->trip));

        $sixPack = $this->captain(['license_type' => LicenseType::Oupv, 'max_passengers_licensed' => 6]);
        $this->assertNull($eligibility->problem($sixPack, $this->trip));
        $big = $this->booking(CarbonImmutable::now()->addDays(20), guests: 8);
        $this->assertSame('Licensed for 6 guests (this trip has 8)', $eligibility->problem($sixPack, $big));

        // Another trip, widened by the turnaround (30 min): ending 20 minutes before this one starts is too close.
        $busy = $this->captain();
        Booking::factory()->at($this->trip->starts_at->subHours(3)->subMinutes(20), 3)->create(['captain_id' => $busy->id]);
        $this->assertSame('Has another trip then', $eligibility->problem($busy, $this->trip));
        $free = $this->captain();
        Booking::factory()->at($this->trip->starts_at->subHours(3)->subMinutes(30), 3)->create(['captain_id' => $free->id]);
        $this->assertNull($eligibility->problem($free, $this->trip), 'exactly the turnaround is fine');
        $cancelled = $this->captain();
        Booking::factory()->cancelled()->at($this->trip->starts_at, 3)->create(['captain_id' => $cancelled->id]);
        $this->assertNull($eligibility->problem($cancelled, $this->trip), 'a cancelled trip frees the captain');

        $off = $this->captain();
        CaptainUnavailability::query()->forceCreate(['captain_id' => $off->id, 'starts_at' => $this->trip->starts_at->subHour(), 'ends_at' => $this->trip->starts_at->addHour()]);
        $this->assertSame('Day off', $eligibility->problem($off, $this->trip));
    }

    public function test_the_team_requests_captains_and_only_eligible_ones_get_offers(): void
    {
        $a = $this->captain(['name' => 'Capt. Amy Santiago']);
        $b = $this->captain(['name' => 'Capt. Ray Holt']);
        $offline = Captain::factory()->create(['name' => 'Capt. No Login']);

        $this->actingAs($this->admin)->get(route('admin.bookings.show', $this->trip->reference))->assertOk()
            ->assertSee('Request captains')->assertSee('Capt. Amy Santiago')->assertSee('No login yet: send an invite');

        $this->requestOffers()->assertRedirect(route('admin.bookings.show', $this->trip->reference).'#captain');
        $offers = CaptainTripOffer::query()->get();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $offers->pluck('captain_id')->all());
        $this->assertTrue($offers->every(fn ($offer) => $offer->pay_cents === 15000 && $offer->status === CaptainOfferStatus::Offered));
        $this->assertTrue($offers->first()->expires_at->equalTo(CarbonImmutable::now()->addHours(24)->startOfSecond()) || $offers->first()->expires_at->diffInSeconds(CarbonImmutable::now()->addHours(24)) < 5);
        Notification::assertSentTo($a->user, TripOffered::class);
        Notification::assertNotSentTo($offline, TripOffered::class);
        $this->assertTrue(AuditLog::query()->where('action', 'booking.captains_requested')->exists());

        // Asking again skips captains who hold an open offer; nobody new → an error.
        $this->requestOffers()->assertSessionHasErrors('captains', null, 'captains');
        $this->assertSame(2, CaptainTripOffer::query()->count());

        // Selected captains only; an unknown ulid is refused.
        $this->requestOffers([str_repeat('Z', 26)])->assertSessionHasErrors('captains.0', null, 'captains');
        $this->requestOffers(null, 500)->assertSessionHasErrors('hours', null, 'captains');
    }

    public function test_the_deadline_never_passes_the_trip_start(): void
    {
        $this->captain();
        $soon = $this->booking(CarbonImmutable::now()->addHours(5));
        $this->actingAs($this->admin)->post(route('admin.bookings.captain.request', $soon->reference), ['who' => 'all', 'hours' => 48])->assertRedirect();
        $this->assertTrue(CaptainTripOffer::query()->sole()->expires_at->equalTo($soon->starts_at));
    }

    public function test_the_first_captain_to_accept_gets_the_trip(): void
    {
        $a = $this->captain();
        $b = $this->captain();
        $c = $this->captain();
        $this->offers()->request($this->trip, $this->admin, null, 24);
        $offerA = CaptainTripOffer::query()->where('captain_id', $a->id)->sole();
        $offerB = CaptainTripOffer::query()->where('captain_id', $b->id)->sole();
        $offerC = CaptainTripOffer::query()->where('captain_id', $c->id)->sole();

        $this->actingAs($c->user)->post(route('captain.offers.decline', $offerC), ['reason' => 'Out of town'])->assertRedirect(route('captain.offers.index'));
        $this->actingAs($b->user)->post(route('captain.offers.accept', $offerB))->assertRedirect(route('captain.trips.show', $this->trip));
        $this->actingAs($a->user)->post(route('captain.offers.accept', $offerA))->assertRedirect(route('captain.offers.index'))
            ->assertSessionHas('error', 'This trip was just taken by another captain.');

        $this->trip->refresh();
        $this->assertSame($b->id, $this->trip->captain_id);
        $this->assertSame(CaptainAssignedVia::Offer, $this->trip->captain_assigned_via);
        $this->assertNotNull($this->trip->captain_acknowledged_at, 'accepting is the acknowledgement');
        $this->assertSame(CaptainOfferStatus::Accepted, $offerB->refresh()->status);
        $this->assertSame(CaptainOfferStatus::Filled, $offerA->refresh()->status);
        $this->assertSame(CaptainOfferStatus::Declined, $offerC->refresh()->status);
        $this->assertSame('Out of town', $offerC->decline_reason);
        Notification::assertSentTo($a->user, TripOfferClosed::class);
        Notification::assertNotSentTo($c->user, TripOfferClosed::class);
        $this->assertTrue(BookingStatusHistory::query()->where('booking_id', $this->trip->id)->where('note', 'like', '%accepted the trip offer%')->exists());

        // Accepting again is a no-op for the winner; the trip is theirs.
        $this->actingAs($b->user)->post(route('captain.offers.accept', $offerB))->assertRedirect(route('captain.trips.show', $this->trip));
        $this->assertSame(1, BookingStatusHistory::query()->where('booking_id', $this->trip->id)->where('note', 'like', '%accepted%')->count());
    }

    public function test_a_captain_cannot_accept_two_overlapping_trips(): void
    {
        $captain = $this->captain();
        $overlap = $this->booking($this->trip->starts_at->addHour());
        $this->offers()->request($this->trip, $this->admin, null, 24);
        $this->offers()->request($overlap, $this->admin, null, 24);
        $first = CaptainTripOffer::query()->where('booking_id', $this->trip->id)->sole();
        $second = CaptainTripOffer::query()->where('booking_id', $overlap->id)->sole();

        $this->offers()->accept($first, $captain);
        try {
            $this->offers()->accept($second, $captain);
            $this->fail('The second overlapping trip was accepted.');
        } catch (ValidationException $e) {
            $this->assertSame('You can\'t take this trip: has another trip then.', $e->validator->errors()->first('offer'));
        }
        $this->assertNull($overlap->refresh()->captain_id);
    }

    public function test_closed_offers_explain_themselves_and_other_captains_get_404(): void
    {
        $captain = $this->captain();
        $other = $this->captain();
        $this->offers()->request($this->trip, $this->admin, [$captain->ulid], 1);
        $offer = CaptainTripOffer::query()->sole();

        // Another captain: the offer, its trip and its buttons are 404.
        $this->actingAs($other->user)->post(route('captain.offers.accept', $offer))->assertNotFound();
        $this->actingAs($other->user)->post(route('captain.offers.decline', $offer))->assertNotFound();
        $this->actingAs($other->user)->get(route('captain.trips.show', $this->trip))->assertNotFound();
        $this->actingAs($captain->user)->get(route('captain.trips.show', $this->trip))->assertOk()->assertSee('Accept trip');

        $this->travel(2)->hours();
        $this->actingAs($captain->user)->post(route('captain.offers.accept', $offer))->assertSessionHas('error', 'This offer expired.');
        $this->actingAs($captain->user)->get(route('captain.trips.show', $this->trip))->assertNotFound();
        $this->assertNull($this->trip->refresh()->captain_id);
    }

    public function test_offers_expire_and_the_team_is_told_when_no_one_took_the_trip(): void
    {
        $this->captain();
        $this->captain();
        $this->offers()->request($this->trip, $this->admin, null, 2);

        $this->artisan('captains:expire-offers')->expectsOutput('Expired 0 trip offers.');
        $this->travel(3)->hours();
        $this->artisan('captains:expire-offers')->expectsOutput('Expired 2 trip offers.');
        $this->artisan('captains:expire-offers')->expectsOutput('Expired 0 trip offers.');
        $this->assertSame(2, CaptainTripOffer::query()->where('status', CaptainOfferStatus::Expired)->count());
        Notification::assertSentOnDemandTimes(CaptainTeamAlert::class, 1);
    }

    public function test_the_team_withdraws_open_offers(): void
    {
        $captain = $this->captain();
        $this->offers()->request($this->trip, $this->admin, null, 24);

        $this->actingAs($captain->user)->delete(route('admin.bookings.captain.withdraw', $this->trip->reference))->assertForbidden();
        $this->actingAs($this->admin)->delete(route('admin.bookings.captain.withdraw', $this->trip->reference))->assertRedirect();
        $this->assertSame(CaptainOfferStatus::Withdrawn, CaptainTripOffer::query()->sole()->status);
        Notification::assertSentTo($captain->user, TripOfferClosed::class);
        $this->actingAs($captain->user)->get(route('captain.offers.index'))->assertOk()->assertSee('No open offers');
    }

    public function test_direct_assignment_acknowledge_reminder_and_reassignment(): void
    {
        $first = $this->captain();
        $second = $this->captain();
        $ineligible = $this->captain(['license_type' => LicenseType::Oupv, 'max_passengers_licensed' => 4]);
        $this->offers()->request($this->trip, $this->admin, [$second->ulid], 24);

        $this->actingAs($this->admin)->post(route('admin.bookings.captain.assign', $this->trip->reference), ['captain' => $ineligible->ulid])
            ->assertSessionHasErrors('captain', null, 'captains');
        $this->actingAs($this->admin)->post(route('admin.bookings.captain.assign', $this->trip->reference), ['captain' => $first->ulid])->assertRedirect();

        $this->trip->refresh();
        $this->assertSame($first->id, $this->trip->captain_id);
        $this->assertSame(CaptainAssignedVia::Direct, $this->trip->captain_assigned_via);
        $this->assertNull($this->trip->captain_acknowledged_at);
        $this->assertSame(CaptainOfferStatus::Withdrawn, CaptainTripOffer::query()->sole()->status, 'open offers are withdrawn');
        Notification::assertSentTo($first->user, TripAssigned::class, fn ($n) => ! $n->reminder);

        // The reminder: once, after Settings → 12 hours; the team is told too.
        $this->artisan('captains:remind-unacknowledged')->expectsOutput('Sent 0 acknowledge reminders.');
        $this->travel(13)->hours();
        $this->artisan('captains:remind-unacknowledged')->expectsOutput('Sent 1 acknowledge reminders.');
        $this->artisan('captains:remind-unacknowledged')->expectsOutput('Sent 0 acknowledge reminders.');
        Notification::assertSentTo($first->user, TripAssigned::class, fn ($n) => $n->reminder);
        Notification::assertSentOnDemand(CaptainTeamAlert::class, fn ($n) => $n->kind === CaptainTeamAlert::NOT_ACKNOWLEDGED);

        $this->actingAs($second->user)->post(route('captain.trips.acknowledge', $this->trip))->assertNotFound();
        $this->actingAs($first->user)->get(route('captain.trips.show', $this->trip))->assertOk()->assertSee('Acknowledge trip');
        $this->actingAs($first->user)->post(route('captain.trips.acknowledge', $this->trip))->assertRedirect(route('captain.trips.show', $this->trip));
        $this->assertNotNull($this->trip->refresh()->captain_acknowledged_at);

        // Reassign: the old captain is told, the new one gets the trip.
        $this->actingAs($this->admin)->post(route('admin.bookings.captain.assign', $this->trip->reference), ['captain' => $second->ulid])->assertRedirect();
        $this->assertSame($second->id, $this->trip->refresh()->captain_id);
        Notification::assertSentTo($first->user, TripUnassigned::class);
        $this->actingAs($first->user)->get(route('captain.trips.show', $this->trip))->assertNotFound();
    }

    public function test_a_captain_gives_a_trip_back_only_before_the_cut_off(): void
    {
        $captain = $this->captain();
        $this->offers()->assign($this->trip, $captain, $this->admin);

        $this->actingAs($captain->user)->post(route('captain.trips.release', $this->trip), ['reason' => 'short'])->assertSessionHasErrors('reason', null, 'release');
        $this->actingAs($captain->user)->post(route('captain.trips.release', $this->trip), ['reason' => 'Family emergency, so sorry.'])->assertRedirect(route('captain.trips.index'));
        $this->trip->refresh();
        $this->assertNull($this->trip->captain_id);
        $this->assertTrue($this->trip->needsCaptain());
        Notification::assertSentOnDemand(CaptainTeamAlert::class, fn ($n) => $n->kind === CaptainTeamAlert::RELEASED && $n->note === 'Family emergency, so sorry.');
        $this->assertTrue(AuditLog::query()->where('action', 'booking.captain_released')->exists());

        // Closer than 48 hours: only the team can remove them.
        $soon = $this->booking(CarbonImmutable::now()->addHours(30));
        $this->offers()->assign($soon, $captain, $this->admin);
        $this->actingAs($captain->user)->post(route('captain.trips.release', $soon), ['reason' => 'Family emergency, so sorry.'])->assertSessionHasErrors('reason', null, 'release');
        $this->assertSame($captain->id, $soon->refresh()->captain_id);

        $this->actingAs($this->admin)->delete(route('admin.bookings.captain.remove', $soon->reference), ['reason' => 'Captain called in sick today.', 'password' => 'wrong'])
            ->assertSessionHasErrors('password', null, 'sensitive');
        $this->actingAs($this->admin)->delete(route('admin.bookings.captain.remove', $soon->reference), ['reason' => 'Captain called in sick today.', 'password' => 'password'])->assertRedirect();
        $this->assertNull($soon->refresh()->captain_id);
        Notification::assertSentTo($captain->user, TripUnassigned::class);
    }

    public function test_captain_pages_and_emails_never_show_the_guests_contact_details(): void
    {
        $captain = $this->captain();
        $this->offers()->request($this->trip, $this->admin, null, 24);
        $offer = CaptainTripOffer::query()->sole();

        foreach ([route('captain.offers.index'), route('captain.trips.show', $this->trip), route('captain.dashboard')] as $page) {
            $this->actingAs($captain->user)->get($page)->assertOk()
                ->assertDontSee('gina.secret@example.com')->assertDontSee('555-0777')->assertDontSee('Private note from the guest');
        }
        $this->actingAs($captain->user)->get(route('captain.trips.show', $this->trip))->assertSee('Gina Linetti')->assertSee('Birthday group, cake on board.');

        $mail = (new TripOffered($offer))->toMail($captain->user)->render();
        $this->assertStringContainsString($this->trip->reference, $mail);
        foreach (['Gina', 'Linetti', 'gina.secret@example.com', '555-0777'] as $secret) {
            $this->assertStringNotContainsString($secret, $mail);
        }
        $this->offers()->accept($offer, $captain);
        $assigned = (new TripAssigned($this->trip->refresh()))->toMail($captain->user)->render();
        foreach (['Gina', 'Linetti', 'gina.secret@example.com', '555-0777'] as $secret) {
            $this->assertStringNotContainsString($secret, $assigned);
        }
    }

    public function test_owner_captained_and_finished_trips_never_need_a_captain(): void
    {
        $this->captain();
        $owners = $this->booking(CarbonImmutable::now()->addDays(3));
        $owners->forceFill(['captain_source' => CaptainSource::Owner])->save();
        $this->assertFalse($owners->needsCaptain());
        $this->assertSame([$this->trip->id], Booking::query()->needsCaptain()->pluck('id')->all());

        $this->actingAs($this->admin)->post(route('admin.bookings.captain.request', $owners->reference), ['who' => 'all', 'hours' => 24])
            ->assertSessionHasErrors('captains', null, 'captains');
        $this->actingAs($this->admin)->get(route('admin.bookings.show', $owners->reference))->assertOk()->assertSee('The boat\'s owner captains this trip.', false)->assertDontSee('Request captains');

        $cancelled = $this->booking(CarbonImmutable::now()->addDays(4));
        $cancelled->forceFill(['status' => BookingStatus::Cancelled])->save();
        $this->actingAs($this->admin)->post(route('admin.bookings.captain.request', $cancelled->reference), ['who' => 'all', 'hours' => 24])
            ->assertSessionHasErrors('captains', null, 'captains');
    }

    public function test_the_admin_captain_actions_need_the_admin(): void
    {
        $captain = $this->captain();
        $customer = User::factory()->create();
        $routes = [
            ['post', route('admin.bookings.captain.request', $this->trip->reference), ['who' => 'all', 'hours' => 24]],
            ['post', route('admin.bookings.captain.assign', $this->trip->reference), ['captain' => $captain->ulid]],
            ['delete', route('admin.bookings.captain.withdraw', $this->trip->reference), []],
        ];
        foreach ($routes as [$method, $url, $data]) {
            $this->post('/logout');
            $this->{$method}($url, $data)->assertRedirect(route('login'));
            $this->actingAs($customer)->{$method}($url, $data)->assertForbidden();
            $this->actingAs($captain->user)->{$method}($url, $data)->assertForbidden();
        }
        $this->assertSame(0, CaptainTripOffer::query()->count());
        $this->assertNull($this->trip->refresh()->captain_id);
    }

    public function test_offer_answers_are_rate_limited(): void
    {
        $captain = $this->captain();
        $this->offers()->request($this->trip, $this->admin, null, 24);
        $offer = CaptainTripOffer::query()->sole();
        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($captain->user)->post(route('captain.offers.decline', $offer));
        }
        $this->actingAs($captain->user)->post(route('captain.offers.accept', $offer))->assertStatus(429);
    }
}
