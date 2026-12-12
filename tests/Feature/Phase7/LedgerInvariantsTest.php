<?php

namespace Tests\Feature\Phase7;

use App\Enums\BoatOwnership;
use App\Enums\ComplaintCategory;
use App\Enums\ComplaintResolution;
use App\Enums\LedgerEntryStatus;
use App\Enums\PayoutMethod;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\LedgerEntry;
use App\Models\OwnerProfile;
use App\Models\User;
use App\Services\ComplaintService;
use App\Services\LedgerService;
use App\Services\PublicCatalog;
use App\Services\SettingsService;
use App\Services\WithdrawalService;
use App\Support\StartTimes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesBookings;
use Tests\Concerns\SeedsPublicCatalog;
use Tests\TestCase;

/**
 * Phase 7 QA (PLAN §15, Phase 7): the ledger's invariants over a whole owner's life — trip → 72 h release →
 * withdrawal paid → a late report with a deduction takes the balance below zero → the next trip pays it back → a
 * withdrawal is possible again. At every step: pending + on hold + available = the sum of the entries; money on hold
 * is never available; every money action is in the audit log.
 */
class LedgerInvariantsTest extends TestCase
{
    use MakesBookings, RefreshDatabase, SeedsPublicCatalog;

    private User $owner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-05-03 10:00:00', 'America/Chicago'));
        $this->seedPublicCatalog();
        $this->owner = User::factory()->owner()->withTwoFactor()->create(['first_name' => 'Marcus']);
        OwnerProfile::factory()->connected()->create(['user_id' => $this->owner->id, 'commission_bp' => 2000]);
        $boat = Boat::query()->where('slug', 'azure')->sole();
        $boat->forceFill(['ownership' => BoatOwnership::Owner, 'owner_id' => $this->owner->id, 'allow_multiple_bookings' => true])->save();
        foreach (range(0, 6) as $day) {
            $boat->availabilityRules()->create(['weekday' => $day, 'is_open' => true, 'start_times' => StartTimes::defaults()]);
        }
        PublicCatalog::flush();
        $this->admin = User::factory()->admin()->create();
        // Reports may come in for 5 days, longer than the 72 h release: a deduction can arrive after a payout.
        app(SettingsService::class)->update(['complaint_window_hours' => 120], $this->admin, 'Longer report window for this test.');
    }

    private function at(string $chicago): void
    {
        $this->travelTo(CarbonImmutable::parse($chicago, 'America/Chicago'));
    }

    /** @return array{pending: int, available: int, on_hold: int, paid: int, in_progress: int, next_release: mixed} */
    private function balances(): array
    {
        $balances = app(LedgerService::class)->balances($this->owner);
        $sum = (int) LedgerEntry::query()->of($this->owner)->where('status', '!=', LedgerEntryStatus::Reversed)->sum('amount_cents');
        $this->assertSame($sum, $balances['pending'] + $balances['on_hold'] + $balances['available'], 'pending + on hold + available = the sum of the entries');
        $held = (int) LedgerEntry::query()->of($this->owner)->where('status', LedgerEntryStatus::OnHold)->sum('amount_cents');
        $this->assertSame($held, $balances['on_hold'], 'money on hold is never counted as available');

        return $balances;
    }

    public function test_a_deduction_after_a_payout_goes_below_zero_and_the_next_trip_pays_it_back(): void
    {
        $guest = User::factory()->create();
        $first = $this->paidTrip($guest, 'azure', '2027-05-12'); // 12:00–15:00
        $net = $this->balances()['pending'];
        $this->assertGreaterThan(5000, $net);
        $this->assertSame(0, $this->balances()['available']);

        $this->at('2027-05-15 14:59');
        $this->artisan('ledger:release')->assertSuccessful();
        $this->assertSame(0, $this->balances()['available']); // a minute early
        $this->at('2027-05-15 15:00');
        $this->artisan('ledger:release')->assertSuccessful();
        $this->assertSame([0, $net], [$this->balances()['pending'], $this->balances()['available']]);

        $withdrawals = app(WithdrawalService::class);
        $payout = $withdrawals->request($this->owner, $net, (string) Str::uuid());
        $this->assertSame([0, $net], [$this->balances()['available'], $this->balances()['in_progress']]);
        $withdrawals->approve($payout, $this->admin, PayoutMethod::Manual, 'Wire 1001', 'Paid by wire');
        $this->assertSame([0, $net, 0], [$this->balances()['available'], $this->balances()['paid'], $this->balances()['in_progress']]);

        // A late report (day 4 of 5): the trip's money is held — it was already paid out, so the balance dips.
        $this->at('2027-05-16 10:00');
        $complaint = app(ComplaintService::class)->open($first, $guest, ComplaintCategory::Cleanliness, 'The cabin was not cleaned and the cooler was broken.', []);
        $this->assertSame([$net, -$net], [$this->balances()['on_hold'], $this->balances()['available']]);
        $this->assertFalse((function () use ($withdrawals) {
            try {
                $withdrawals->request($this->owner, 5000, (string) Str::uuid());

                return true;
            } catch (ValidationException) {
                return false;
            }
        })(), 'nothing can be withdrawn while the balance is below zero');

        $deduction = 6000;
        app(ComplaintService::class)->resolve($complaint, $this->admin, ComplaintResolution::Deduction->value, $deduction, 0, 'Cleaning was missed, so we deduct the cleaning cost.', 'Photos confirm it.');
        $this->assertSame([0, -$deduction], [$this->balances()['on_hold'], $this->balances()['available']]);

        // The next trip pays the deduction back when it is released.
        $this->at('2027-05-17 10:00');
        $this->paidTrip($guest, 'azure', '2027-05-20');
        $second = $this->balances()['pending'];
        $this->at('2027-05-23 15:00');
        $this->artisan('ledger:release')->assertSuccessful();
        $this->assertSame($second - $deduction, $this->balances()['available']);

        $again = $withdrawals->request($this->owner, $second - $deduction, (string) Str::uuid());
        $withdrawals->approve($again, $this->admin, PayoutMethod::Manual, 'Wire 1002', 'Paid by wire');
        $final = $this->balances();
        $this->assertSame([0, 0, 0, $net + $second - $deduction], [$final['available'], $final['pending'], $final['on_hold'], $final['paid']]);

        foreach (['payout.requested' => 2, 'payout.paid_manually' => 2, 'complaint.opened' => 1, 'complaint.resolved' => 1] as $action => $count) {
            $this->assertSame($count, AuditLog::query()->where('action', $action)->count(), $action);
        }
    }
}
