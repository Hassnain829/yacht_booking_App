<?php

namespace Tests\Feature\Phase7;

use App\Actions\Booking\ConfirmPaidBooking;
use App\Enums\BoatOwnership;
use App\Enums\BoatStatus;
use App\Enums\BookingItemType;
use App\Enums\BookingStatus;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\Payee;
use App\Enums\PaymentIntentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\LedgerEntry;
use App\Models\OwnerProfile;
use App\Models\Refund;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\PublicCatalog;
use App\Services\RefundService;
use App\Support\Payments\Intent;
use App\Support\StartTimes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\MakesBookings;
use Tests\Concerns\SeedsPublicCatalog;
use Tests\TestCase;

/**
 * Phase 7.2 — the owners' ledger (user decision 2026-12-09): a paid trip on an owner's boat earns the owner every
 * line paid to them, less our commission on the charter only (their own rate, fixed at booking time); a house boat's
 * money is all the platform's. A cancelled trip's refund takes back the same share of the earnings; a refund on a
 * trip that ran doesn't. Entries are append-only and written once, whatever is retried.
 */
class LedgerTest extends TestCase
{
    use MakesBookings, RefreshDatabase, SeedsPublicCatalog;

    private User $owner;

    private Boat $boat;

    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-05-03 10:00:00', 'America/Chicago'));
        $this->seedPublicCatalog();
        $this->owner = User::factory()->owner()->create(['first_name' => 'Marcus']);
        OwnerProfile::factory()->create(['user_id' => $this->owner->id, 'commission_bp' => 1500]);
        $this->boat = Boat::query()->where('slug', 'azure')->sole();
        $this->boat->forceFill(['ownership' => BoatOwnership::Owner, 'owner_id' => $this->owner->id, 'allow_multiple_bookings' => true])->save();
        foreach (range(0, 6) as $day) {
            $this->boat->availabilityRules()->create(['weekday' => $day, 'is_open' => true, 'start_times' => StartTimes::defaults()]);
        }
        PublicCatalog::flush();
        $this->guest = User::factory()->create();
    }

    /** @return array<string, int> type → cents */
    private function entries(Booking $booking): array
    {
        return LedgerEntry::query()->where('booking_id', $booking->id)->orderBy('id')->get()
            ->mapWithKeys(fn (LedgerEntry $entry) => [$entry->type->value => $entry->amount_cents])->all();
    }

    private function ownerLines(Booking $booking, ?BookingItemType $type = null): int
    {
        return (int) $booking->items->where('payee', Payee::Owner)->when($type !== null, fn ($items) => $items->where('type', $type))->sum('amount_cents');
    }

    public function test_a_paid_trip_earns_the_owner_their_lines_less_commission_on_the_charter_only(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12')->load('items');
        $charter = $this->ownerLines($trip, BookingItemType::Charter);
        $this->assertGreaterThan(0, $charter);

        $this->assertSame(['earning' => $this->ownerLines($trip), 'commission' => -(int) round($charter * 0.15)], $this->entries($trip));
        $earning = LedgerEntry::query()->where('booking_id', $trip->id)->where('type', LedgerEntryType::Earning)->sole();
        $this->assertSame([LedgerEntryStatus::Pending, $this->owner->id], [$earning->status, $earning->account_id]);
        $this->assertTrue($earning->available_at->equalTo(CarbonImmutable::parse($trip->ends_at)->addHours(72)));
        $this->assertSame(1500, LedgerEntry::query()->where('type', LedgerEntryType::Commission)->sole()->meta['commission_bp']);

        $net = $this->ownerLines($trip) - (int) round($charter * 0.15);
        $balances = app(LedgerService::class)->balances($this->owner);
        $this->assertSame([$net, 0, 0, 0], [$balances['pending'], $balances['available'], $balances['on_hold'], $balances['paid']]);

        // The commission is fixed when the trip is booked: a later rate change doesn't touch it.
        $this->owner->ownerProfile->forceFill(['commission_bp' => 3000])->save();
        $this->assertSame($net, app(LedgerService::class)->balances($this->owner->fresh())['pending']);
    }

    public function test_a_house_boat_and_an_unpaid_hold_write_nothing(): void
    {
        $this->boat->forceFill(['ownership' => BoatOwnership::House, 'owner_id' => null])->save();
        PublicCatalog::flush();
        $this->paidTrip($this->guest, 'azure', '2027-05-12');
        $this->holdTrip($this->guest, 'azure', '2027-05-13');
        $this->assertSame(0, LedgerEntry::query()->count());
    }

    public function test_gratuity_and_the_owners_captain_and_add_ons_are_all_the_owners(): void
    {
        $booking = Booking::factory()->create(['boat_id' => $this->boat->id, 'amount_paid_cents' => 200000, 'total_cents' => 200000]);
        foreach ([[BookingItemType::Charter, 100000, Payee::Owner], [BookingItemType::Captain, 20000, Payee::Owner], [BookingItemType::Cleaning, 10000, Payee::Owner],
            [BookingItemType::Addon, 5000, Payee::Owner], [BookingItemType::Package, 30000, Payee::Platform], [BookingItemType::Gratuity, 24000, Payee::Owner], [BookingItemType::Tax, 11000, Payee::Platform]] as $i => [$type, $cents, $payee]) {
            BookingItem::query()->forceCreate(['booking_id' => $booking->id, 'type' => $type, 'label' => $type->value, 'quantity' => 1, 'unit_amount_cents' => $cents, 'amount_cents' => $cents, 'payee' => $payee, 'sort' => $i]);
        }

        app(LedgerService::class)->recordBooking($booking);
        app(LedgerService::class)->recordBooking($booking->fresh()); // a retry writes nothing

        $this->assertSame(['earning' => 135000, 'commission' => -15000, 'gratuity' => 24000], $this->entries($booking));
    }

    public function test_the_same_payment_confirmed_twice_writes_once_and_entries_are_append_only(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12');
        $payment = $trip->payments()->sole();
        app(ConfirmPaidBooking::class)->handle($payment, new Intent((string) $payment->provider_intent_id, PaymentIntentStatus::Succeeded, $payment->amount_cents));
        $this->assertSame(2, LedgerEntry::query()->count());

        $entry = LedgerEntry::query()->first();
        $entry->status = LedgerEntryStatus::Available; // only its status may move
        $entry->save();
        try {
            $entry->forceFill(['amount_cents' => 1])->save();
            $this->fail('An amount must never change.');
        } catch (LogicException) {
        }
        $this->expectException(LogicException::class);
        $entry->delete();
    }

    public function test_a_cancelled_trips_full_refund_takes_back_all_the_owners_earnings(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12'); // Moderate, 9 days ahead: 100%
        $this->actingAs($this->guest)->post("/account/trips/{$trip->ulid}/cancel", ['reason' => 'plans', 'note' => null, 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $refund = Refund::query()->where('booking_id', $trip->id)->sole();
        $this->assertSame(2, LedgerEntry::query()->count(), 'nothing comes off until the money actually goes back');

        app(RefundService::class)->approve($refund, User::factory()->admin()->create(), $refund->amount_cents, 'Policy refund.');
        $this->assertSame(RefundStatus::Succeeded, $refund->fresh()->status);
        $reversal = LedgerEntry::query()->where('type', LedgerEntryType::RefundReversal)->sole();
        $this->assertSame([0, LedgerEntryStatus::Pending, $refund->id], [(int) LedgerEntry::query()->sum('amount_cents'), $reversal->status, $reversal->refund_id]);
        $this->assertSame(0, app(LedgerService::class)->balances($this->owner)['pending']);

        app(RefundService::class)->applyStatus($refund->fresh(), RefundStatus::Succeeded); // the webhook says it again
        $this->assertSame(1, LedgerEntry::query()->where('type', LedgerEntryType::RefundReversal)->count());
        $this->actingAs($this->owner)->get('/owner/earnings')->assertOk()->assertSee($trip->reference)->assertSee('Refunded');
    }

    public function test_partial_refunds_take_back_the_same_share_never_more_than_was_earned(): void
    {
        $booking = Booking::factory()->cancelled()->create(['boat_id' => $this->boat->id, 'amount_paid_cents' => 100000, 'total_cents' => 100000]);
        BookingItem::query()->forceCreate(['booking_id' => $booking->id, 'type' => BookingItemType::Charter, 'label' => 'Charter', 'quantity' => 1, 'unit_amount_cents' => 80000, 'amount_cents' => 80000, 'payee' => Payee::Owner, 'sort' => 0]);
        app(LedgerService::class)->recordBooking($booking); // 80,000 − 15% = 68,000
        $first = Refund::factory()->for($booking)->create(['amount_cents' => 47000, 'fee_cents' => 3000, 'status' => RefundStatus::Pending]);
        $second = Refund::factory()->for($booking)->create(['amount_cents' => 60000, 'status' => RefundStatus::Pending]);

        app(RefundService::class)->applyStatus($first, RefundStatus::Succeeded); // 50% given back (the card fee counts)
        $this->assertSame(-34000, (int) LedgerEntry::query()->where('type', LedgerEntryType::RefundReversal)->sum('amount_cents'));
        app(RefundService::class)->applyStatus($second, RefundStatus::Succeeded); // more than was paid in all: capped
        $this->assertSame(0, (int) LedgerEntry::query()->where('booking_id', $booking->id)->sum('amount_cents'));
    }

    public function test_a_refund_on_a_trip_that_ran_leaves_the_owners_earnings(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12');
        $before = (int) LedgerEntry::query()->sum('amount_cents');
        app(RefundService::class)->issue($trip, User::factory()->admin()->create(), 5000, RefundReason::Complaint, 'Goodwill after a complaint.', (string) Str::uuid());
        $this->assertSame(RefundStatus::Succeeded, Refund::query()->sole()->status);
        $this->assertSame($before, (int) LedgerEntry::query()->sum('amount_cents'), 'the team deducts from an owner only on purpose (7.4 / 7.5)');
    }

    public function test_the_earnings_page_shows_the_owners_own_ledger_only(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12');
        $net = (int) LedgerEntry::query()->sum('amount_cents');

        $this->actingAs($this->owner)->get('/owner/earnings')->assertOk()->assertSee($trip->reference)->assertSee(money($net, 'always'))
            ->assertSee('Pending')->assertSee('Available May 15'); // the trip ends May 12 → + 72 h
        $this->actingAs($this->owner)->get('/owner/payouts')->assertOk()->assertSee('Pending: '.money($net, 'always'), false);
        $this->actingAs($this->owner)->get('/owner/bookings')->assertOk()->assertSee(money($net, 'never'));

        $other = User::factory()->owner()->create();
        $this->actingAs($other)->get('/owner/earnings')->assertOk()->assertDontSee($trip->reference)->assertSee('first trip');
        $this->assertSame(0, app(LedgerService::class)->balances($other)['pending']);
        $this->actingAs($this->guest)->get('/owner/earnings')->assertForbidden();
        $this->post('/logout');
        $this->get('/owner/earnings')->assertRedirect('/login');
    }

    public function test_the_backfill_writes_what_the_hooks_would_have_once(): void
    {
        $paid = Booking::factory()->create(['boat_id' => $this->boat->id, 'amount_paid_cents' => 50000, 'total_cents' => 50000]);
        $cancelled = Booking::factory()->cancelled()->create(['boat_id' => $this->boat->id, 'amount_paid_cents' => 50000, 'total_cents' => 50000]);
        $house = Booking::factory()->create(['boat_id' => Boat::factory()->create(['status' => BoatStatus::Published])->id, 'amount_paid_cents' => 50000]);
        foreach ([$paid, $cancelled, $house] as $booking) {
            BookingItem::query()->forceCreate(['booking_id' => $booking->id, 'type' => BookingItemType::Charter, 'label' => 'Charter', 'quantity' => 1, 'unit_amount_cents' => 40000, 'amount_cents' => 40000, 'payee' => $booking->is($house) ? Payee::Platform : Payee::Owner, 'sort' => 0]);
        }
        Refund::factory()->for($cancelled)->succeeded()->create(['amount_cents' => 50000]);

        $this->artisan('ledger:backfill')->assertSuccessful()->expectsOutputToContain('wrote 5 ledger entries');
        $this->artisan('ledger:backfill')->assertSuccessful()->expectsOutputToContain('wrote 0 ledger entries');
        $this->assertSame([34000, 0], [(int) LedgerEntry::query()->where('booking_id', $paid->id)->sum('amount_cents'), (int) LedgerEntry::query()->where('booking_id', $cancelled->id)->sum('amount_cents')]);
        $this->assertSame(0, LedgerEntry::query()->where('booking_id', $house->id)->count());
        $this->assertSame(BookingStatus::Cancelled, $cancelled->fresh()->status);
    }
}
