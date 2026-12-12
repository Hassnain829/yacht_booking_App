<?php

namespace Tests\Feature\Phase7;

use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\PayoutMethod;
use App\Enums\PayoutStatus;
use App\Models\AuditLog;
use App\Models\LedgerEntry;
use App\Models\OwnerProfile;
use App\Models\Payout;
use App\Models\User;
use App\Notifications\OwnerPayoutsChanged;
use App\Notifications\WithdrawalUpdated;
use App\Services\LedgerService;
use App\Services\Payments\PayoutGateway;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesStripeApi;
use Tests\TestCase;

/**
 * Phase 7.5–7.6 — the admin decides withdrawals: a Stripe Connect transfer (one idempotency key per attempt: a refused
 * transfer is sent again with the next key, one Stripe never answered with the same key — never twice), or a bank
 * transfer the admin made (D26); hold and reject (the amount goes back). Pausing an owner's payouts and manual
 * adjustments. Everything is admin only, needs a reason + the password, is audit-logged, emails the owner and is rate
 * limited. The owners' ledgers and the CSV exports.
 */
class AdminPayoutTest extends TestCase
{
    use FakesStripeApi, RefreshDatabase;

    private User $owner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = User::factory()->owner()->withTwoFactor()->create(['first_name' => 'Marcus', 'last_name' => 'Reed']);
        OwnerProfile::factory()->connected()->create(['user_id' => $this->owner->id, 'stripe_account_id' => 'acct_test_marcus']);
        $this->admin = User::factory()->admin()->create();
        $this->credit($this->owner, 120000);
    }

    private function credit(User $owner, int $cents): void
    {
        app(LedgerService::class)->adjust($owner, $cents, 'Opening balance', $this->admin, (string) Str::uuid());
    }

    private function payout(int $cents = 50000, ?User $owner = null): Payout
    {
        return app(WithdrawalService::class)->request($owner ?? $this->owner, $cents, (string) Str::uuid());
    }

    private function useStripe(): void
    {
        $this->fakeStripeApi();
        $this->app->forgetInstance(PayoutGateway::class);
    }

    /** @param  array<string, mixed>  $fields */
    private function act(string $action, Payout $payout, array $fields = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->post(route('admin.payouts.'.$action, $payout), $fields + [
            'reason' => 'Checked the owner\'s trips and balance.',
            'password' => 'password',
            'dialog' => $action.'-'.$payout->ulid,
        ]);
    }

    /** @param  array<string, mixed>  $fields */
    private function control(string $action, array $fields, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->from('/admin/payouts')->post(route('admin.payouts.'.$action), $fields + [
            'owner' => $this->owner->ulid,
            'reason' => 'Agreed with the owner by phone today.',
            'password' => 'password',
            'dialog' => $action.'-modal',
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    /** The "sensitive" bag's message for a field (the dialog shows it) contains this. */
    private function assertSensitiveError(string $field, string $needle): void
    {
        $this->assertStringContainsString($needle, (string) session('errors')?->getBag('sensitive')->first($field));
    }

    private function entryStatus(Payout $payout): LedgerEntryStatus
    {
        return LedgerEntry::query()->where('payout_id', $payout->id)->where('type', LedgerEntryType::Payout)->sole()->status;
    }

    private function available(): int
    {
        return app(LedgerService::class)->balances($this->owner)['available'];
    }

    /** @return array<string, mixed> a transfer as Stripe sends it */
    private function stripeTransfer(string $id = 'tr_test_1', int $amount = 50000): array
    {
        return ['id' => $id, 'object' => 'transfer', 'amount' => $amount, 'currency' => 'usd', 'destination' => 'acct_test_marcus'];
    }

    public function test_only_admins_see_and_decide_withdrawals(): void
    {
        $payout = $this->payout();
        $this->get('/admin/payouts')->assertRedirect('/login');
        $this->post(route('admin.payouts.approve', $payout), ['method' => 'manual'])->assertRedirect('/login');
        foreach ([$this->owner, User::factory()->create()] as $user) {
            $this->actingAs($user)->get('/admin/payouts')->assertForbidden();
            $this->act('approve', $payout, ['method' => 'stripe_connect'], $user)->assertForbidden();
            $this->actingAs($user)->post(route('admin.payouts.pause'), ['owner' => $this->owner->ulid, 'paused' => 1])->assertForbidden();
        }
        $this->assertSame(PayoutStatus::Requested, $payout->fresh()->status);

        $this->actingAs($this->admin)->post('/admin/payouts/'.Str::ulid().'/approve', ['method' => 'manual'])->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/payouts/owners/'.User::factory()->create()->ulid)->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/payouts')->assertOk()
            ->assertSee($payout->reference)->assertSee('Marcus Reed')->assertSee('Waiting for approval')->assertSee('available balance $700.00');
    }

    public function test_approving_sends_one_stripe_transfer_to_the_owners_account(): void
    {
        $this->useStripe();
        $payout = $this->payout();
        $this->stripeAnswers('POST /v1/transfers', $this->stripeTransfer());

        $this->act('approve', $payout, ['method' => 'stripe_connect', 'reason' => ''])->assertSessionHasErrors(['reason'], null, 'sensitive');
        $this->act('approve', $payout, ['method' => 'stripe_connect', 'password' => 'wrong-password'])->assertSessionHasErrors(['password'], null, 'sensitive');
        $this->act('approve', $payout, ['method' => 'paypal'])->assertSessionHasErrors(['method'], null, 'sensitive');
        $this->assertCount(0, $this->stripeRequests);

        $this->act('approve', $payout, ['method' => 'stripe_connect', 'amount' => '999999', 'destination' => 'acct_evil'])
            ->assertRedirect(route('admin.payouts.index', ['tab' => 'history']).'#payout-'.$payout->ulid)->assertSessionHas('status', fn ($s) => str_contains($s, 'is paid'));

        $payout->refresh();
        $this->assertSame([PayoutStatus::Paid, PayoutMethod::StripeConnect, 'tr_test_1', 1, $this->admin->id], [$payout->status, $payout->method, $payout->provider_transfer_id, $payout->attempts, $payout->reviewed_by]);
        $this->assertNotNull($payout->paid_at);
        $this->assertSame(LedgerEntryStatus::Paid, $this->entryStatus($payout));
        $balances = app(LedgerService::class)->balances($this->owner);
        $this->assertSame([70000, 50000, 0], [$balances['available'], $balances['paid'], $balances['in_progress']]);

        $request = $this->lastStripeRequest('POST /v1/transfers');
        $this->assertSame('payout-'.$payout->ulid.'-1', $request['idempotency_key']);
        $this->assertSame(['amount' => 50000, 'currency' => 'usd', 'destination' => 'acct_test_marcus'], array_intersect_key($request['params'], array_flip(['amount', 'currency', 'destination'])));
        $this->assertSame($payout->reference, $request['params']['metadata']['payout']);

        $this->assertSame('Checked the owner\'s trips and balance.', AuditLog::query()->where('action', 'payout.approved')->sole()->reason);
        $this->assertSame(1, AuditLog::query()->where('action', 'payout.sent')->count());
        Notification::assertSentTo($this->owner, WithdrawalUpdated::class, fn (WithdrawalUpdated $n) => $n->kind === WithdrawalUpdated::PAID);

        $this->act('approve', $payout, ['method' => 'stripe_connect'])->assertSessionHasErrors(['action'], null, 'sensitive');
        $this->assertSensitiveError('action', 'decided already');
        $this->act('reject', $payout, ['note' => 'Trying to undo a paid one.'])->assertSessionHasErrors(['action'], null, 'sensitive');
        $this->assertCount(1, collect($this->stripeRequests)->where('path', '/v1/transfers'));
        $this->actingAs($this->owner)->get('/owner/payouts')->assertOk()->assertSee('Paid');
    }

    public function test_a_refused_transfer_fails_keeps_the_amount_reserved_and_is_sent_again_with_a_new_key(): void
    {
        $this->useStripe();
        $payout = $this->payout();
        $this->stripeAnswers('POST /v1/transfers', ['error' => ['type' => 'invalid_request_error', 'code' => 'balance_insufficient', 'message' => 'You have insufficient available funds in your Stripe account.']], 400);

        $this->act('approve', $payout, ['method' => 'stripe_connect'])->assertSessionHas('status', fn ($s) => str_contains($s, 'Stripe refused'));
        $payout->refresh();
        $this->assertSame(PayoutStatus::Failed, $payout->status);
        $this->assertStringContainsString('insufficient available funds', $payout->failure_reason);
        $this->assertSame(LedgerEntryStatus::Available, $this->entryStatus($payout));
        $this->assertSame(70000, $this->available());
        $this->get('/admin/payouts')->assertOk()->assertSee('Transfer failed')->assertSee('insufficient available funds')->assertSee('Send again');
        $this->actingAs($this->owner)->get('/owner/payouts')->assertOk()->assertSee('Being sent')->assertDontSee('insufficient');

        $this->stripeAnswers('POST /v1/transfers', $this->stripeTransfer('tr_test_2'));
        $this->act('retry', $payout)->assertSessionHas('status', fn ($s) => str_contains($s, 'is paid'));
        $this->assertSame([PayoutStatus::Paid, 'tr_test_2', 2], [$payout->fresh()->status, $payout->fresh()->provider_transfer_id, $payout->fresh()->attempts]);
        $this->assertSame('payout-'.$payout->ulid.'-2', $this->lastStripeRequest('POST /v1/transfers')['idempotency_key']);
        $this->act('retry', $payout)->assertSessionHasErrors(['action'], null, 'sensitive');
    }

    public function test_when_stripe_doesnt_answer_the_same_key_is_sent_again_so_it_is_never_paid_twice(): void
    {
        $this->useStripe();
        $payout = $this->payout();
        $this->stripeAnswers('POST /v1/transfers', ['error' => ['type' => 'api_error', 'message' => 'An unknown error occurred']], 500);

        $this->act('approve', $payout, ['method' => 'stripe_connect'])->assertSessionHas('status', fn ($s) => str_contains($s, "didn't answer"));
        $this->assertSame([PayoutStatus::Processing, null], [$payout->fresh()->status, $payout->fresh()->failure_reason]);
        $this->act('hold', $payout, ['note' => 'Trying to hold one being sent.'])->assertSessionHasErrors(['action'], null, 'sensitive');
        $this->act('reject', $payout, ['note' => 'Trying to reject one being sent.'])->assertSessionHasErrors(['action'], null, 'sensitive');

        $this->stripeAnswers('POST /v1/transfers', $this->stripeTransfer());
        $this->artisan('payments:reconcile')->assertSuccessful(); // too soon: left alone
        $this->assertSame(PayoutStatus::Processing, $payout->fresh()->status);
        $this->travel(11)->minutes();
        $this->artisan('payments:reconcile')->expectsOutputToContain('withdrawals sent again: 1')->assertSuccessful();

        $this->assertSame(PayoutStatus::Paid, $payout->fresh()->status);
        $keys = collect($this->stripeRequests)->where('path', '/v1/transfers')->pluck('idempotency_key')->unique()->values()->all();
        $this->assertSame(['payout-'.$payout->ulid.'-1'], $keys);
    }

    public function test_a_bank_transfer_the_admin_made_is_recorded_without_stripe(): void
    {
        $payout = $this->payout();
        $this->owner->ownerProfile->forceFill(['connect_status' => 'restricted', 'payouts_enabled' => false])->save();

        $this->act('approve', $payout, ['method' => 'stripe_connect'])->assertSessionHasErrors(['action'], null, 'sensitive');
        $this->assertSensitiveError('action', "Stripe payout account isn't active");
        $this->act('approve', $payout, ['method' => 'manual'])->assertSessionHasErrors(['manual_reference'], null, 'sensitive');
        $this->act('approve', $payout, ['method' => 'manual', 'manual_reference' => '<b>Wire</b> 123'])->assertSessionHasErrors(['manual_reference'], null, 'sensitive');
        $this->assertSame(PayoutStatus::Requested, $payout->fresh()->status);

        $this->act('approve', $payout, ['method' => 'manual', 'manual_reference' => 'Wire 2026-12-14 #48213'])->assertSessionHas('status', fn ($s) => str_contains($s, 'is paid'));
        $payout->refresh();
        $this->assertSame([PayoutStatus::Paid, PayoutMethod::Manual, 'Wire 2026-12-14 #48213', null], [$payout->status, $payout->method, $payout->manual_reference, $payout->provider_transfer_id]);
        $this->assertSame(LedgerEntryStatus::Paid, $this->entryStatus($payout));
        $this->assertSame(1, AuditLog::query()->where('action', 'payout.paid_manually')->count());
        Notification::assertSentTo($this->owner, WithdrawalUpdated::class, fn (WithdrawalUpdated $n) => $n->kind === WithdrawalUpdated::PAID);
        $this->get('/admin/payouts?tab=history')->assertOk()->assertSee('Bank transfer (manual)')->assertSee('Ref Wire 2026-12-14 #48213');
    }

    public function test_hold_and_reject_tell_the_owner_and_rejecting_gives_the_amount_back(): void
    {
        $payout = $this->payout();
        $this->act('hold', $payout)->assertSessionHasErrors(['note'], null, 'sensitive');
        $this->act('hold', $payout, ['note' => 'short'])->assertSessionHasErrors(['note'], null, 'sensitive');
        $this->act('hold', $payout, ['note' => 'Waiting for your updated insurance certificate.'])->assertSessionHas('status');
        $this->assertSame(PayoutStatus::OnHold, $payout->fresh()->status);
        Notification::assertSentTo($this->owner, WithdrawalUpdated::class, fn (WithdrawalUpdated $n) => $n->kind === WithdrawalUpdated::HELD);
        $this->actingAs($this->owner)->get('/owner/payouts')->assertOk()->assertSee('On hold')->assertSee('Waiting for your updated insurance certificate.');
        $this->act('hold', $payout, ['note' => 'Holding it a second time.'])->assertSessionHasErrors(['action'], null, 'sensitive');

        $this->act('reject', $payout, ['note' => 'The certificate expired, please upload a new one.'])->assertSessionHas('status');
        $this->assertSame(PayoutStatus::Rejected, $payout->fresh()->status);
        $this->assertSame(LedgerEntryStatus::Reversed, $this->entryStatus($payout));
        $this->assertSame(120000, $this->available());
        Notification::assertSentTo($this->owner, WithdrawalUpdated::class, fn (WithdrawalUpdated $n) => $n->kind === WithdrawalUpdated::REJECTED);
        $this->assertSame(['payout.held', 'payout.rejected'], AuditLog::query()->where('subject_type', 'payout')->whereIn('action', ['payout.held', 'payout.rejected'])->orderBy('id')->pluck('action')->all());
        $this->act('reject', $payout, ['note' => 'Rejecting it a second time.'])->assertSessionHasErrors(['action'], null, 'sensitive');
        $this->actingAs($this->owner)->get('/owner/earnings')->assertOk()->assertDontSee('Withdrawal '.$payout->reference);
    }

    public function test_paused_payouts_and_a_balance_below_zero_stop_the_approval(): void
    {
        $payout = $this->payout();
        $this->control('pause', ['paused' => 1])->assertSessionHasErrors(['note'], null, 'sensitive');
        $this->control('pause', ['paused' => 1, 'owner' => User::factory()->create()->ulid, 'note' => 'Insurance certificate expired.'])->assertSessionHasErrors(['owner'], null, 'sensitive');
        $this->control('pause', ['paused' => 1, 'note' => 'Insurance certificate expired.'])->assertSessionHas('status');
        $profile = $this->owner->ownerProfile->fresh();
        $this->assertSame([true, 'Insurance certificate expired.'], [$profile->payouts_paused, $profile->payouts_paused_reason]);
        Notification::assertSentTo($this->owner, OwnerPayoutsChanged::class, fn (OwnerPayoutsChanged $n) => $n->kind === OwnerPayoutsChanged::PAUSED);
        $this->assertSame(1, AuditLog::query()->where('action', 'payouts.paused')->count());
        $this->actingAs($this->owner)->get('/owner/payouts')->assertOk()->assertSee('Payouts are paused by our team')->assertSee('Insurance certificate expired.');

        $this->act('approve', $payout, ['method' => 'manual', 'manual_reference' => 'Wire 123'])->assertSessionHasErrors(['action'], null, 'sensitive');
        $this->assertSensitiveError('action', 'payouts are paused');
        $this->control('pause', ['paused' => 1, 'note' => 'Pausing it a second time.'])->assertSessionHasErrors(['action'], null, 'sensitive');
        $this->control('pause', ['paused' => 0])->assertSessionHas('status');
        $this->assertFalse($this->owner->ownerProfile->fresh()->payouts_paused);
        Notification::assertSentTo($this->owner, OwnerPayoutsChanged::class, fn (OwnerPayoutsChanged $n) => $n->kind === OwnerPayoutsChanged::RESUMED);

        $this->credit($this->owner, -100000); // a deduction after the request: the balance is now −$300
        $this->assertSame(-30000, $this->available());
        $this->act('approve', $payout, ['method' => 'manual', 'manual_reference' => 'Wire 123'])->assertSessionHasErrors(['action'], null, 'sensitive');
        $this->assertSensitiveError('action', 'below zero');
        $this->assertSame(PayoutStatus::Requested, $payout->fresh()->status);
    }

    public function test_adjustments_are_written_once_and_shown_to_the_owner(): void
    {
        $key = (string) Str::uuid();
        $fields = ['amount' => '150.25', 'description' => 'Fuel refill paid by us on CYB-7K3P9Q', 'idempotency_key' => $key];
        $this->control('adjust', $fields)->assertRedirect('/admin/payouts')->assertSessionHas('status');
        $this->control('adjust', $fields)->assertRedirect('/admin/payouts')->assertHeader('Idempotent-Replayed', 'true');
        $entry = LedgerEntry::query()->where('type', LedgerEntryType::Adjustment)->where('created_by', $this->admin->id)->latest('id')->firstOrFail();
        $this->assertSame([15025, LedgerEntryStatus::Available, 'Fuel refill paid by us on CYB-7K3P9Q', 'adjustment:'.$key], [$entry->amount_cents, $entry->status, $entry->description, $entry->idempotency_key]);
        $this->assertSame(1, LedgerEntry::query()->where('idempotency_key', 'adjustment:'.$key)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'ledger.adjusted')->count());
        Notification::assertSentToTimes($this->owner, OwnerPayoutsChanged::class, 1);

        $this->travel(61)->seconds(); // a fresh minute for the admin-sensitive limit
        foreach (['0', '0.00', 'abc', '-100000.01', '1.234', '10e3'] as $bad) {
            $this->control('adjust', ['amount' => $bad, 'description' => 'Fuel refill paid by us'])->assertSessionHasErrors(['amount'], null, 'sensitive');
        }
        $this->control('adjust', ['amount' => '-50', 'description' => '<script>alert(1)</script>'])->assertSessionHasErrors(['description'], null, 'sensitive');
        $this->control('adjust', ['amount' => '-50', 'description' => 'Damaged cushion replaced'])->assertSessionHas('status');
        $this->assertSame(120000 + 15025 - 5000, $this->available());
        $this->travel(61)->seconds();
        $this->actingAs($this->admin)->post(route('admin.payouts.adjust'), ['owner' => $this->owner->ulid, 'amount' => '5', 'description' => 'No key here'])
            ->assertRedirect()->assertSessionHasErrors(); // a form without its idempotency key is refused
        $this->assertSame(0, LedgerEntry::query()->where('description', 'No key here')->count());

        $this->actingAs($this->owner)->get('/owner/earnings')->assertOk()->assertSee('Fuel refill paid by us on CYB-7K3P9Q')->assertSee('Damaged cushion replaced');
    }

    public function test_the_owners_ledgers_and_the_csv_exports(): void
    {
        $paid = $this->payout(30000);
        app(WithdrawalService::class)->approve($paid, $this->admin, PayoutMethod::Manual, 'Wire 77', 'Paid by wire');
        $sneaky = User::factory()->owner()->withTwoFactor()->create(['first_name' => '=HYPERLINK("http://x")', 'last_name' => 'Fox']);
        OwnerProfile::factory()->connected()->create(['user_id' => $sneaky->id]);
        $this->credit($sneaky, 10000);
        $open = $this->payout(6000, $sneaky);

        $this->actingAs($this->admin)->get('/admin/payouts?tab=requests')->assertOk()->assertSee($open->reference)->assertDontSee($paid->reference);
        $this->get('/admin/payouts?tab=history')->assertOk()->assertSee($paid->reference)->assertDontSee($open->reference);
        $this->get('/admin/payouts?tab=owners')->assertOk()->assertSee('Marcus Reed')->assertSee('$900.00')->assertSee('$300.00');
        $listed = $this->get('/admin/payouts?tab=owners&q=marcus')->assertOk()->viewData('records')->getCollection()->pluck('id')->all();
        $this->assertSame([$this->owner->id], $listed);
        $this->get('/admin/payouts?tab=nonsense&q='.urlencode("' OR 1=1 --"))->assertOk()->assertSee('No withdrawals match this search');

        $csv = $this->get('/admin/payouts/export?tab=requests')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->streamedContent();
        $this->assertStringContainsString($open->reference, $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(""http://x"") Fox"', $csv); // a formula is kept as text
        $this->assertStringNotContainsString($paid->reference, $csv);

        $this->get(route('admin.payouts.owner', $this->owner))->assertOk()->assertSee('Opening balance')->assertSee($paid->reference)->assertSee('Bank transfer (manual)')
            ->assertSee('STRIPE TEST BANK');
        $ledger = $this->get(route('admin.payouts.owner.export', $this->owner))->assertOk()->streamedContent();
        $this->assertStringContainsString('Withdrawal '.$paid->reference, $ledger);
        $this->assertStringContainsString('"Paid out",-300.00', $ledger);
    }

    public function test_admin_payout_actions_are_rate_limited(): void
    {
        $payout = $this->payout();
        foreach (range(1, 10) as $i) {
            $this->act('hold', $payout)->assertSessionHasErrors(['note'], null, 'sensitive');
        }
        $this->act('hold', $payout)->assertTooManyRequests();
    }
}
