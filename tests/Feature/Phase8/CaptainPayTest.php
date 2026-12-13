<?php

namespace Tests\Feature\Phase8;

use App\Enums\BookingItemType;
use App\Enums\BookingStatus;
use App\Enums\CaptainSource;
use App\Enums\ComplaintStatus;
use App\Enums\LedgerAccount;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\Payee;
use App\Enums\PayoutStatus;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\BookingComplaint;
use App\Models\BookingItem;
use App\Models\Captain;
use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Models\User;
use App\Notifications\CaptainPayChanged;
use App\Services\BookingService;
use App\Services\CaptainOfferService;
use App\Services\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 8.4 (PLAN §7.8, D29, D31) — captain pay: the pay fixed when the captain got the trip + the guest's gratuity
 * are written when the trip runs (completed or no-show; never for an owner-captained or cancelled trip), pending for
 * 72 h like an owner's earnings; the captain's earnings page (their own only); the team records bank payments (never
 * more than is owed) and adjustments (sensitive, idempotent, emailed); D29: the complaint screen says whose captain
 * drove and a report about our captain can take from that trip's captain pay instead of the owner.
 */
class CaptainPayTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Captain $captain;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $this->captain = Captain::factory()->withAccount()->create(['name' => 'Capt. Amy Santiago', 'pay_rate_cents' => 5000]);
    }

    /** A trip our captain drove, ended; with a 30.00 gratuity line for the captain. */
    private function ranTrip(?Boat $boat = null, bool $complete = true): Booking
    {
        $this->travelTo(CarbonImmutable::now()->subDays(2));
        $trip = Booking::factory()->at(CarbonImmutable::now()->addDay(), 3)->create(array_filter(['boat_id' => $boat?->id, 'contact_email' => 'guest@example.com']));
        app(CaptainOfferService::class)->assign($trip, $this->captain, $this->admin);
        BookingItem::query()->forceCreate(['booking_id' => $trip->id, 'type' => BookingItemType::Gratuity, 'label' => 'Crew gratuity (20%)', 'quantity' => 1,
            'unit_amount_cents' => 3000, 'amount_cents' => 3000, 'payee' => Payee::Captain, 'sort' => 9]);
        $this->travelBack();
        if ($complete) {
            app(BookingService::class)->completeEndedTrips();
        }

        return $trip->refresh();
    }

    /** @return array<string, int> type => cents */
    private function captainEntries(Booking $trip): array
    {
        return LedgerEntry::query()->where('booking_id', $trip->id)->where('account_type', LedgerAccount::Captain)->orderBy('id')
            ->get()->mapWithKeys(fn (LedgerEntry $entry) => [$entry->type->value => $entry->amount_cents])->all();
    }

    /** @param  array<string, mixed>  $fields */
    private function sensitive(string $url, array $fields, string $dialog): TestResponse
    {
        return $this->actingAs($this->admin)->post($url, $fields + ['reason' => 'Paid by wire from the business account.', 'password' => 'password', 'dialog' => $dialog, 'idempotency_key' => (string) Str::uuid()]);
    }

    public function test_a_trip_our_captain_drove_pays_them_once_it_ends_with_the_pay_fixed_when_they_got_it(): void
    {
        $trip = $this->ranTrip(complete: false);
        $this->captain->forceFill(['pay_rate_cents' => 9900])->save(); // after the assignment: doesn't change this trip
        app(BookingService::class)->completeEndedTrips();
        $trip->refresh();

        $this->assertSame(BookingStatus::Completed, $trip->status);
        $this->assertSame(['earning' => 15000, 'gratuity' => 3000], $this->captainEntries($trip));
        $earning = LedgerEntry::query()->where('booking_id', $trip->id)->where('account_type', LedgerAccount::Captain)->where('type', LedgerEntryType::Earning)->sole();
        $this->assertSame([LedgerEntryStatus::Pending, $this->captain->user_id], [$earning->status, (int) $earning->account_id]);
        $this->assertTrue($earning->available_at->equalTo($trip->ends_at->addHours(72)));
        $this->assertSame(0, LedgerEntry::query()->where('account_type', LedgerAccount::Owner)->count(), 'a house boat writes nothing for owners');

        app(LedgerService::class)->recordCaptainTrip($trip);
        app(BookingService::class)->completeEndedTrips();
        $this->assertCount(2, LedgerEntry::query()->where('account_type', LedgerAccount::Captain)->get(), 'idempotent');

        $this->travelTo($trip->ends_at->addHours(73));
        app(LedgerService::class)->release();
        $this->assertSame(18000, app(LedgerService::class)->balances($this->captain->user, LedgerAccount::Captain)['available']);
    }

    public function test_no_captain_pay_for_an_owner_captained_or_cancelled_trip_but_a_no_show_pays(): void
    {
        $owners = Booking::factory()->at(CarbonImmutable::now()->subDays(2))->create(['captain_source' => CaptainSource::Owner]);
        $cancelled = $this->ranTrip(complete: false);
        $cancelled->forceFill(['status' => BookingStatus::Cancelled])->save();
        app(BookingService::class)->completeEndedTrips();
        app(LedgerService::class)->recordCaptainTrip($cancelled->refresh());
        $this->assertSame([], $this->captainEntries($owners));
        $this->assertSame([], $this->captainEntries($cancelled));

        $noShow = $this->ranTrip(complete: false);
        app(BookingService::class)->changeStatusByAdmin($noShow, BookingStatus::NoShow, $this->admin, 'The guests never came to the dock.');
        $this->assertSame(['earning' => 15000, 'gratuity' => 3000], $this->captainEntries($noShow));
    }

    public function test_the_captain_sees_only_their_own_earnings(): void
    {
        $trip = $this->ranTrip();
        $other = Captain::factory()->withAccount()->create();

        $this->get(route('captain.earnings'))->assertRedirect(route('login'));
        $this->actingAs($this->captain->user)->get(route('captain.earnings'))->assertOk()
            ->assertSee($trip->reference)->assertSee('$180.00')->assertSee('$150.00 pay + $30.00 gratuity')->assertDontSee('guest@example.com');
        $this->actingAs($other->user)->get(route('captain.earnings'))->assertOk()->assertDontSee($trip->reference);
        $this->actingAs(User::factory()->create())->get(route('captain.earnings'))->assertForbidden();
        $pending = Captain::factory()->withAccount()->pending()->create();
        $this->actingAs($pending->user)->get(route('captain.earnings'))->assertRedirect(route('captain.dashboard'));
    }

    public function test_the_team_records_a_bank_payment_up_to_what_is_owed(): void
    {
        $trip = $this->ranTrip();
        $this->travelTo($trip->ends_at->addHours(73));
        app(LedgerService::class)->release();
        $url = route('admin.captains.pay.store', $this->captain);

        $this->get(route('admin.captains.pay', $this->captain))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->owner()->create())->get(route('admin.captains.pay', $this->captain))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.captains.pay', $this->captain))->assertOk()->assertSee('Owed now')->assertSee('$180.00')->assertSee($trip->reference);

        $this->sensitive($url, ['amount' => '180.01', 'bank_reference' => 'Chase wire 0042'], 'pay-modal')->assertSessionHasErrors(['amount'], null, 'sensitive');
        $this->sensitive($url, ['amount' => '0', 'bank_reference' => 'Chase wire 0042'], 'pay-modal')->assertSessionHasErrors(['amount'], null, 'sensitive');
        $this->sensitive($url, ['amount' => '100', 'bank_reference' => '<b>x</b>'], 'pay-modal')->assertSessionHasErrors(['bank_reference'], null, 'sensitive');
        $this->assertSame(0, Payout::query()->count());

        $key = (string) Str::uuid();
        $fields = ['amount' => '150', 'bank_reference' => 'Chase wire 0042', 'reason' => 'Paid by wire from the business account.', 'password' => 'password', 'dialog' => 'pay-modal', 'idempotency_key' => $key];
        $this->actingAs($this->admin)->post($url, $fields)->assertRedirect(route('admin.captains.pay', $this->captain));
        $this->actingAs($this->admin)->post($url, $fields)->assertRedirect(); // the same form again: one payment

        $payout = Payout::query()->sole();
        $this->assertSame([LedgerAccount::Captain, PayoutStatus::Paid, 15000, 'Chase wire 0042'], [$payout->payee_type, $payout->status, $payout->amount_cents, $payout->manual_reference]);
        $balances = app(LedgerService::class)->balances($this->captain->user, LedgerAccount::Captain);
        $this->assertSame([3000, 15000], [$balances['available'], $balances['paid']]);
        Notification::assertSentTo($this->captain->user, CaptainPayChanged::class, fn (CaptainPayChanged $n) => $n->kind === CaptainPayChanged::PAID && $n->cents === 15000);
        $this->actingAs($this->admin)->get(route('admin.payouts.index', ['tab' => 'history']))->assertOk()->assertDontSee($payout->reference); // owners' withdrawals only
        $this->actingAs($this->captain->user)->get(route('captain.earnings'))->assertSee($payout->reference)->assertSee('Chase wire 0042');

        // Adjustments: signed, never zero, available at once.
        $adjust = route('admin.captains.pay.adjust', $this->captain);
        $this->sensitive($adjust, ['amount' => '0', 'description' => 'Nothing at all'], 'adjust-modal')->assertSessionHasErrors(['amount'], null, 'sensitive');
        $this->sensitive($adjust, ['amount' => '-20', 'description' => 'Fuel can lost on CYB trip'], 'adjust-modal')->assertRedirect();
        $this->assertSame(1000, app(LedgerService::class)->balances($this->captain->user, LedgerAccount::Captain)['available']);

        for ($i = 0; $i < 10; $i++) {
            $this->sensitive($url, ['amount' => '1', 'bank_reference' => 'Chase wire 0043'], 'pay-modal');
        }
        $this->sensitive($url, ['amount' => '1', 'bank_reference' => 'Chase wire 0043'], 'pay-modal')->assertStatus(429);
    }

    public function test_a_report_about_our_captain_can_take_from_their_pay_instead_of_the_owner(): void
    {
        $owner = User::factory()->owner()->create();
        $boat = Boat::factory()->ownedBy($owner)->create(['captain_source' => CaptainSource::Platform]);
        $trip = $this->ranTrip($boat);
        $complaint = BookingComplaint::factory()->create(['booking_id' => $trip->id, 'owner_id' => $owner->id, 'boat_id' => $boat->id, 'category' => 'captain', 'description' => 'The captain was rude and late to the dock.']);

        $this->actingAs($this->admin)->get(route('admin.complaints.index'))->assertOk()
            ->assertSee('Our captain')->assertSee('Capt. Amy Santiago')->assertSee('Deduct from our captain')->assertSee('Our captain drove this trip.');

        $resolve = fn (array $fields) => $this->actingAs($this->admin)->post(route('admin.complaints.resolve', $complaint), $fields + [
            'note' => 'We spoke with the captain about the delay.', 'reason' => 'Reviewed the report.', 'password' => 'password', 'dialog' => 'resolve-'.$complaint->ulid]);
        $resolve(['outcome' => 'no_action', 'captain_deduction' => '180.01'])->assertSessionHasErrors(['captain_deduction'], null, 'sensitive');
        $resolve(['outcome' => 'no_action', 'captain_deduction' => '50'])->assertRedirect();

        $complaint->refresh();
        $this->assertSame([ComplaintStatus::Resolved, 5000, 0], [$complaint->status, $complaint->captain_deduction_cents, $complaint->deduction_cents]);
        $this->assertSame(['earning' => 15000, 'gratuity' => 3000, 'deduction' => -5000], $this->captainEntries($trip));
        Notification::assertSentTo($this->captain->user, CaptainPayChanged::class, fn (CaptainPayChanged $n) => $n->kind === CaptainPayChanged::DEDUCTED
            && str_contains($n->detail, $trip->reference) && ! str_contains($n->detail, 'guest@example.com'));
    }

    public function test_a_rejected_report_and_an_owner_captained_trip_take_nothing_from_a_captain(): void
    {
        $trip = $this->ranTrip();
        $complaint = BookingComplaint::factory()->create(['booking_id' => $trip->id]);
        $this->actingAs($this->admin)->post(route('admin.complaints.resolve', $complaint), ['outcome' => 'reject', 'captain_deduction' => '50',
            'note' => 'Our captain followed the safety rules.', 'reason' => 'Reviewed the report.', 'password' => 'password', 'dialog' => 'resolve-'.$complaint->ulid])->assertRedirect();
        $this->assertSame(0, $complaint->refresh()->captain_deduction_cents);
        $this->assertArrayNotHasKey('deduction', $this->captainEntries($trip));

        $owner = User::factory()->owner()->create();
        $ownersTrip = Booking::factory()->at(CarbonImmutable::now()->subDays(2))->create(['boat_id' => Boat::factory()->ownedBy($owner)->create()->id, 'captain_source' => CaptainSource::Owner, 'status' => BookingStatus::Completed]);
        BookingComplaint::factory()->create(['booking_id' => $ownersTrip->id, 'owner_id' => $owner->id]);
        $this->actingAs($this->admin)->get(route('admin.complaints.index'))->assertOk()->assertSee('The owner\'s own captain', false);
    }
}
