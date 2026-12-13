<?php

namespace Tests\Feature\Phase8;

use App\Actions\Booking\ConfirmPaidBooking;
use App\Enums\BookingStatus;
use App\Enums\CaptainSource;
use App\Enums\ExtensionStatus;
use App\Enums\LedgerAccount;
use App\Enums\PaymentIntentStatus;
use App\Enums\PaymentStatus;
use App\Models\Boat;
use App\Models\BoatBlock;
use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\Captain;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\TripExtended;
use App\Services\AvailabilityService;
use App\Services\CaptainEligibility;
use App\Services\CaptainOfferService;
use App\Services\TripExtensionService;
use App\Support\Payments\Intent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 8.5 (PLAN §7.9, D20, R14–R17) — trip extensions: only during the trip and before the cut-off, whole hours,
 * only while the boat AND our captain are free (the next booking + buffer, a block, the captain's next trip +
 * turnaround), never past the longest trip; the hold takes the time from everyone else (a new booking, another
 * captain offer) and runs under the boat's lock; payment confirmed only by the provider (replay-safe); a late payment
 * whose time was taken is not applied; the endpoint security set (guest, other guest 404, invalid 422, 429, double).
 */
class TripExtensionTest extends TestCase
{
    use RefreshDatabase;

    private User $guest;

    private Boat $boat;

    private Booking $trip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->guest = User::factory()->create();
        $this->boat = Boat::factory()->create(['buffer_minutes' => 30, 'allow_multiple_bookings' => true]);
        // Running now: started an hour ago, ends in two hours.
        $this->trip = $this->booking(CarbonImmutable::now()->subHour()->startOfMinute(), 3, ['customer_id' => $this->guest->id]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function booking(CarbonImmutable $startsAt, int $hours = 3, array $attributes = []): Booking
    {
        return Booking::factory()->at($startsAt, $hours)->create($attributes + [
            'boat_id' => $this->boat->id,
            'payment_status' => PaymentStatus::Paid,
            'contact_first_name' => 'Gina', 'contact_last_name' => 'Linetti', 'contact_email' => 'gina@example.com',
            'pricing_snapshot' => ['rate_cents' => 40000, 'captain_rate_cents' => 5000, 'tax_rate_bp' => 1000, 'gratuity_pct' => 20,
                'weekend' => false, 'ownership' => 'house', 'captain_source' => 'platform', 'crew_count' => 1],
            'total_cents' => 150000, 'amount_paid_cents' => 150000, 'subtotal_cents' => 120000,
        ]);
    }

    private function service(): TripExtensionService
    {
        return app(TripExtensionService::class);
    }

    /** @return list<int> */
    private function hoursOffered(?Booking $trip = null): array
    {
        return array_column($this->service()->options(($trip ?? $this->trip)->refresh())['options'], 'hours');
    }

    private function extend(int|string $hours, ?string $key = null): TestResponse
    {
        return $this->actingAs($this->guest)->post(route('account.trips.extension.store', $this->trip), ['hours' => $hours, 'idempotency_key' => $key ?? (string) Str::uuid()]);
    }

    public function test_options_are_whole_hours_up_to_the_next_booking_and_its_buffer(): void
    {
        $this->assertSame([1, 2, 3, 4, 5], $this->hoursOffered(), 'free evening: up to the longest trip (8 h)');

        // Another guest's trip starts 2 h 40 min after ours ends; with the 30-min buffer only 2 h 10 min is free → +2 h.
        $next = $this->booking($this->trip->ends_at->addMinutes(160), 2);
        $this->assertSame([1, 2], $this->hoursOffered());

        // Right after ours (inside the buffer): no extension at all, and the guest is told why — never whose trip it is.
        $next->forceFill(['starts_at' => $this->trip->ends_at->addMinutes(20), 'ends_at' => $this->trip->ends_at->addMinutes(140)])->save();
        $options = $this->service()->options($this->trip->refresh());
        $this->assertFalse($options['available']);
        $this->assertStringContainsString('booked right after your trip', $options['reason']);
        $this->actingAs($this->guest)->get(route('account.trips.show', $this->trip))->assertOk()->assertSee('Extend your trip')
            ->assertSee('booked right after your trip')->assertDontSee($next->reference);
        $this->extend(1)->assertRedirect(route('account.trips.show', $this->trip).'#extend');
        $this->assertSame(0, BookingExtension::query()->count());
    }

    public function test_a_block_a_hold_and_the_captains_next_trip_or_day_off_limit_the_extension(): void
    {
        BoatBlock::factory()->create(['boat_id' => $this->boat->id, 'starts_at' => $this->trip->ends_at->addMinutes(90), 'ends_at' => $this->trip->ends_at->addHours(6)]);
        $this->assertSame([1], $this->hoursOffered(), 'block 1.5 h after the end, minus the 30-min buffer → +1 h');
        BoatBlock::query()->delete();

        // Our captain's next trip (on another boat) starts 3 h after ours ends; turnaround 30 min → +2 h.
        $captain = Captain::factory()->withAccount()->create(['pay_rate_cents' => 5000]);
        $this->trip->forceFill(['captain_id' => $captain->id, 'captain_pay_cents' => 15000])->save();
        Booking::factory()->at($this->trip->ends_at->addHours(3), 2)->create(['captain_id' => $captain->id]);
        $this->assertSame([1, 2], $this->hoursOffered());

        // An owner-captained trip ignores our captains (the owner drives).
        $this->trip->forceFill(['captain_source' => CaptainSource::Owner])->save();
        $this->assertSame([1, 2, 3, 4, 5], $this->hoursOffered());
    }

    public function test_only_during_the_trip_before_the_cutoff_on_a_boat_that_allows_it(): void
    {
        $later = $this->booking(CarbonImmutable::now()->addDays(3), 3, ['customer_id' => $this->guest->id]);
        $this->assertStringContainsString('once it has started', $this->service()->options($later)['reason']);

        $this->travelTo($this->trip->ends_at->subMinutes(29));
        $this->assertStringContainsString('until 30 minutes before', $this->service()->options($this->trip->refresh())['reason']);
        $this->travelBack();

        $this->boat->forceFill(['extensions_enabled' => false])->save();
        $this->assertStringContainsString('aren\'t offered on this yacht', $this->service()->options($this->trip->refresh())['reason']);
    }

    public function test_the_hold_takes_the_time_from_a_new_booking_and_from_captain_offers(): void
    {
        $this->extend(2)->assertRedirect();
        $extension = BookingExtension::query()->sole();
        $this->assertSame([ExtensionStatus::Hold, 2], [$extension->status, $extension->hours]);
        $this->assertTrue($extension->new_ends_at->equalTo($this->trip->ends_at->addHours(2)));

        // Another guest asking for the time right after our trip is refused while the hold lasts.
        $busy = app(AvailabilityService::class)->busyIntervals($this->boat, $this->trip->ends_at->addHour(), $this->trip->ends_at->addHours(3));
        $this->assertCount(1, $busy);
        $this->assertTrue($busy[0]['ends_at']->equalTo($extension->new_ends_at->addMinutes(30)), 'the extra time + the buffer');

        // A captain down for our trip can't be given a trip inside the extra time either.
        $captain = Captain::factory()->withAccount()->create();
        $this->trip->forceFill(['captain_id' => $captain->id])->save();
        $other = Booking::factory()->at($this->trip->ends_at->addMinutes(90), 2)->create(['boat_id' => Boat::factory()->create()->id]);
        $this->assertSame('Has another trip then', app(CaptainEligibility::class)->problem($captain->load('user'), $other));

        // Once the hold runs out, the time is free again.
        $this->travelTo($extension->hold_expires_at->addSecond());
        $this->assertSame([], app(AvailabilityService::class)->busyIntervals($this->boat, $this->trip->ends_at->addHour(), $this->trip->ends_at->addHours(3)));
        $this->assertSame(1, $this->service()->expireHolds());
        $this->assertSame(ExtensionStatus::Expired, $extension->refresh()->status);
    }

    public function test_a_new_booking_made_first_wins_and_the_hold_is_refused(): void
    {
        $this->assertSame([1, 2, 3, 4, 5], $this->hoursOffered());
        $this->booking($this->trip->ends_at->addMinutes(90), 2); // booked while the guest was choosing

        $this->extend(3)->assertRedirect(route('account.trips.show', $this->trip).'#extend');
        $this->assertSame(0, BookingExtension::query()->count());
        $this->actingAs($this->guest)->get(route('account.trips.show', $this->trip))->assertSee('You can add up to 1 hour.');
    }

    public function test_picking_again_replaces_the_earlier_hold_and_the_same_request_twice_holds_once(): void
    {
        $key = (string) Str::uuid();
        $this->extend(1, $key)->assertRedirect();
        $first = BookingExtension::query()->sole();
        $this->actingAs($this->guest)->post(route('account.trips.extension.store', $this->trip), ['hours' => 1, 'idempotency_key' => $key])->assertRedirect();
        $this->assertSame(1, BookingExtension::query()->count(), 'double click: one hold');

        $this->extend(3)->assertRedirect();
        $this->assertSame(ExtensionStatus::Cancelled, $first->refresh()->status);
        $this->assertSame(3, BookingExtension::query()->where('status', ExtensionStatus::Hold)->sole()->hours);
    }

    public function test_the_endpoints_check_who_asks_and_what(): void
    {
        $this->post(route('account.trips.extension.store', $this->trip), ['hours' => 1, 'idempotency_key' => (string) Str::uuid()])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->post(route('account.trips.extension.store', $this->trip), ['hours' => 1, 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
        $this->extend('1.5')->assertSessionHasErrors('hours');
        $this->extend(0)->assertSessionHasErrors('hours');
        $this->assertSame(0, BookingExtension::query()->count());

        $this->extend(1)->assertRedirect();
        $extension = BookingExtension::query()->sole();
        $this->actingAs(User::factory()->create())->get(route('account.trips.extension.show', [$this->trip, $extension]))->assertNotFound();
        $otherTrip = $this->booking(CarbonImmutable::now()->addDays(5), 3, ['customer_id' => $this->guest->id]);
        $this->actingAs($this->guest)->get(route('account.trips.extension.show', [$otherTrip, $extension]))->assertNotFound();
        $this->actingAs($this->guest)->get(route('account.trips.extension.show', [$this->trip, $extension]))->assertOk()
            ->assertSee('Extend your trip')->assertSee('$585.00')->assertSee('Pay $585.00');

        for ($i = 0; $i < 10; $i++) {
            $this->extend(1);
        }
        $this->extend(1)->assertStatus(429);
    }

    public function test_paying_moves_the_end_writes_the_lines_and_tells_everyone_once(): void
    {
        $owner = User::factory()->owner()->create();
        $this->boat->forceFill(['ownership' => 'owner', 'owner_id' => $owner->id])->save();
        $this->trip->forceFill(['pricing_snapshot' => ['ownership' => 'owner'] + $this->trip->pricing_snapshot])->save();
        $captain = Captain::factory()->withAccount()->create(['pay_rate_cents' => 5000]);
        app(CaptainOfferService::class); // the captain was down for it before the trip started
        $this->trip->forceFill(['captain_id' => $captain->id, 'captain_pay_cents' => 15000, 'captain_assigned_at' => now()->subDay()])->save();
        $oldEnd = $this->trip->ends_at;

        $this->extend(2)->assertRedirect();
        $extension = BookingExtension::query()->sole();
        $this->actingAs($this->guest)->postJson(route('account.trips.extension.pay', [$this->trip, $extension]), ['card' => null, 'save_card' => false], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('data.amount_cents', 117000)->assertJsonPath('data.provider', 'fake');
        $this->actingAs($this->guest)->postJson(route('account.trips.extension.test-card', [$this->trip, $extension]), ['brand' => 'Visa', 'last4' => '4242', 'decline' => false], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk();

        $trip = $this->trip->refresh();
        $this->assertSame(ExtensionStatus::Paid, $extension->refresh()->status);
        $this->assertTrue($trip->ends_at->equalTo($oldEnd->addHours(2)));
        // 2 h: charter 800 + captain 100, tax 10% 90, gratuity 20% 180 → 1,170.00; the captain's pay grows 150 → 250.
        $this->assertSame([5, 150000 + 117000, 150000 + 117000, 15000 + 10000], [$trip->hours, $trip->total_cents, $trip->amount_paid_cents, $trip->captain_pay_cents]);
        $this->assertSame(4, $trip->items()->whereNotNull('booking_extension_id')->count()); // charter, captain, tax, gratuity
        $this->assertSame(1, LedgerEntry::query()->where('account_type', LedgerAccount::Owner)->where('idempotency_key', 'extension:'.$extension->id.':earning')->count());
        $this->assertSame(80000, LedgerEntry::query()->where('idempotency_key', 'extension:'.$extension->id.':earning')->value('amount_cents'));
        Notification::assertSentTo($captain->user, TripExtended::class, fn (TripExtended $n) => str_contains($n->toMail($captain->user)->rawAttachments[0]['data'], 'UID:captain-')
            && ! str_contains(implode("\n", $n->toMail($captain->user)->introLines), 'Linetti'));
        Notification::assertSentTo($owner, TripExtended::class);
        Notification::assertSentOnDemandTimes(TripExtended::class, 2); // the guest (receipt + .ics) and the team

        // A replayed webhook changes nothing.
        $payment = Payment::query()->where('kind', 'extension')->sole();
        app(ConfirmPaidBooking::class)->handle($payment, new Intent((string) $payment->provider_intent_id, PaymentIntentStatus::Succeeded, $payment->amount_cents));
        $this->assertSame([5, 267000], [$trip->refresh()->hours, $trip->amount_paid_cents]);
        $this->actingAs($this->guest)->get(route('account.trips.show', $this->trip))->assertSee('Extra time · yacht charter');
    }

    public function test_a_declined_card_or_a_late_payment_whose_time_was_taken_moves_nothing(): void
    {
        $this->extend(1)->assertRedirect();
        $extension = BookingExtension::query()->sole();
        $pay = fn () => $this->actingAs($this->guest)->postJson(route('account.trips.extension.pay', [$this->trip, $extension]), [], ['Idempotency-Key' => (string) Str::uuid()]);
        $pay()->assertOk();
        $this->actingAs($this->guest)->postJson(route('account.trips.extension.test-card', [$this->trip, $extension]), ['brand' => 'Visa', 'last4' => '0002', 'decline' => true], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(422)->assertJsonValidationErrors('card');
        $this->assertSame(ExtensionStatus::Hold, $extension->refresh()->status);

        // The hold runs out, someone books the time, then the payment arrives (a slow bank): not applied, flagged.
        $payment = Payment::query()->where('kind', 'extension')->sole();
        $this->travelTo($extension->hold_expires_at->addMinute());
        $this->service()->expireHolds();
        $this->booking($this->trip->ends_at->addMinutes(30), 2);
        $payment->forceFill(['status' => PaymentIntentStatus::RequiresPayment])->save();
        app(ConfirmPaidBooking::class)->handle($payment, new Intent((string) $payment->provider_intent_id, PaymentIntentStatus::Succeeded, $payment->amount_cents));

        $trip = $this->trip->refresh();
        $this->assertSame(ExtensionStatus::Expired, $extension->refresh()->status);
        $this->assertSame([3, BookingStatus::Confirmed], [$trip->hours, $trip->status]);
        $this->assertStringContainsString('Extension paid', (string) $trip->admin_notes);
    }
}
