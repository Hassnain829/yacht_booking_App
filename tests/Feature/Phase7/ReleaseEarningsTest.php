<?php

namespace Tests\Feature\Phase7;

use App\Enums\BoatOwnership;
use App\Enums\BookingStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\LedgerEntry;
use App\Models\OwnerProfile;
use App\Models\Refund;
use App\Models\User;
use App\Services\BookingService;
use App\Services\LedgerService;
use App\Services\PublicCatalog;
use App\Support\StartTimes;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\MakesBookings;
use Tests\Concerns\SeedsPublicCatalog;
use Tests\TestCase;

/**
 * Phase 7.3 — trips that ended become completed (so the guest can report a problem), and the owners' pending
 * earnings become available 72 hours after the trip, a trip at a time — not while a refund on it waits or a
 * chargeback on it is open. Running the jobs again changes nothing. The owner dashboard's earnings come from the ledger.
 */
class ReleaseEarningsTest extends TestCase
{
    use MakesBookings, RefreshDatabase, SeedsPublicCatalog;

    private User $owner;

    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-05-03 10:00:00', 'America/Chicago'));
        $this->seedPublicCatalog();
        $this->owner = User::factory()->owner()->create(['first_name' => 'Marcus']);
        OwnerProfile::factory()->create(['user_id' => $this->owner->id, 'commission_bp' => 1500]);
        $boat = Boat::query()->where('slug', 'azure')->sole();
        $boat->forceFill(['ownership' => BoatOwnership::Owner, 'owner_id' => $this->owner->id, 'allow_multiple_bookings' => true])->save();
        foreach (range(0, 6) as $day) {
            $boat->availabilityRules()->create(['weekday' => $day, 'is_open' => true, 'start_times' => StartTimes::defaults()]);
        }
        PublicCatalog::flush();
        $this->guest = User::factory()->create();
    }

    private function at(string $chicago): void
    {
        $this->travelTo(CarbonImmutable::parse($chicago, 'America/Chicago'));
    }

    /** @return list<string> the trip's entries' statuses */
    private function statuses(Booking $trip): array
    {
        return LedgerEntry::query()->where('booking_id', $trip->id)->orderBy('id')->get()->map(fn (LedgerEntry $entry) => $entry->status->value)->unique()->values()->all();
    }

    public function test_trips_that_ended_become_completed_and_no_others(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12'); // 12:00–15:00 Chicago
        $later = $this->paidTrip($this->guest, 'azure', '2027-05-13');
        $hold = $this->holdTrip($this->guest, 'azure', '2027-05-11');

        $this->at('2027-05-12 14:59');
        $this->artisan('bookings:complete')->assertSuccessful();
        $this->assertSame(BookingStatus::Confirmed, $trip->fresh()->status);

        $this->at('2027-05-12 15:00');
        $this->artisan('bookings:complete')->expectsOutputToContain('Completed 1 trips.')->assertSuccessful();
        $trip->refresh();
        $this->assertSame(BookingStatus::Completed, $trip->status);
        $this->assertNotNull($trip->completed_at);
        $last = $trip->statusHistory()->reorder()->orderByDesc('id')->first();
        $this->assertSame([BookingStatus::Completed->value, 'The trip ended', null], [$last->to_status instanceof BookingStatus ? $last->to_status->value : $last->to_status, $last->note, $last->actor_id]);
        $this->assertSame(BookingStatus::Confirmed, $later->fresh()->status);
        $this->assertNotSame(BookingStatus::Completed, $hold->fresh()->status);

        // Again: nothing more to do. The team can still record a no-show afterwards.
        $this->assertSame(0, app(BookingService::class)->completeEndedTrips());
        $this->assertArrayHasKey(BookingStatus::NoShow->value, app(BookingService::class)->adminTargets($trip));
    }

    public function test_earnings_become_available_72_hours_after_the_trip_and_not_a_minute_before(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12');
        $ledger = app(LedgerService::class);
        $net = $ledger->balances($this->owner)['pending'];
        $this->assertGreaterThan(0, $net);

        $this->at('2027-05-15 14:59');
        $this->artisan('ledger:release')->expectsOutputToContain('Released 0 ledger entries.')->assertSuccessful();
        $this->assertSame(['pending'], $this->statuses($trip));

        $this->at('2027-05-15 15:00');
        $this->artisan('ledger:release')->expectsOutputToContain('Released 2 ledger entries.')->assertSuccessful();
        $this->assertSame(['available'], $this->statuses($trip));
        $balances = $ledger->balances($this->owner);
        $this->assertSame([0, $net], [$balances['pending'], $balances['available']]);

        $this->assertSame(0, $ledger->release()); // a second run changes nothing
        $this->assertSame($net, $ledger->balances($this->owner)['available']);
    }

    public function test_a_refund_waiting_or_an_open_chargeback_holds_the_trip_until_it_is_settled(): void
    {
        $refunded = $this->paidTrip($this->guest, 'azure', '2027-05-12');
        $disputed = $this->paidTrip($this->guest, 'azure', '2027-05-12', '16:00');
        $clean = $this->paidTrip($this->guest, 'azure', '2027-05-13');
        $refund = tap((new Refund)->forceFill([
            'booking_id' => $refunded->id, 'amount_cents' => 5000, 'fee_cents' => 0, 'reason' => RefundReason::Admin,
            'status' => RefundStatus::Pending, 'idempotency_key' => (string) Str::uuid(),
        ]))->save();
        $dispute = tap((new Dispute)->forceFill([
            'booking_id' => $disputed->id, 'provider' => 'fake', 'provider_dispute_id' => 'dp_test_1', 'amount_cents' => 10000,
            'reason' => 'fraudulent', 'status' => 'needs_response',
        ]))->save();

        $this->at('2027-05-20 10:00');
        app(LedgerService::class)->release();
        $this->assertSame([['pending'], ['pending'], ['available']], [$this->statuses($refunded), $this->statuses($disputed), $this->statuses($clean)]);

        $refund->forceFill(['status' => RefundStatus::Failed])->save();
        $dispute->forceFill(['status' => 'won'])->save();
        app(LedgerService::class)->release();
        $this->assertSame([['available'], ['available']], [$this->statuses($refunded), $this->statuses($disputed)]);
    }

    public function test_the_owner_dashboard_shows_what_trips_that_ran_earned(): void
    {
        $ran = $this->paidTrip($this->guest, 'azure', '2027-05-12');
        $this->paidTrip($this->guest, 'azure', '2027-05-25'); // still to come: not earned yet
        $this->at('2027-05-13 09:00');
        $earned = (int) LedgerEntry::query()->where('booking_id', $ran->id)->sum('amount_cents');

        $this->assertSame($earned, app(LedgerService::class)->earnedToDate($this->owner));
        $this->actingAs($this->owner)->get('/owner')->assertOk()->assertSee(money($earned, 'always'));
    }

    public function test_both_jobs_are_scheduled(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn (Event $event) => (string) $event->command);

        $this->assertTrue($commands->contains(fn (string $command) => str_contains($command, 'bookings:complete')));
        $this->assertTrue($commands->contains(fn (string $command) => str_contains($command, 'ledger:release')));
    }
}
