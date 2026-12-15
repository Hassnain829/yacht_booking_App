<?php

namespace Tests\Feature\Phase7;

use App\Enums\BookingStatus;
use App\Enums\PaymentIntentStatus;
use App\Enums\PayoutMethod;
use App\Enums\PlatformPayoutStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingComplaint;
use App\Models\OwnerProfile;
use App\Models\Payment;
use App\Models\PlatformPayout;
use App\Models\Refund;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PayoutGateway;
use App\Services\PlatformFinance;
use App\Services\WithdrawalService;
use App\Support\Payments\PlatformBalance;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesStripeApi;
use Tests\TestCase;

/**
 * Phase 7.6 (D27) — Admin → Finance: the Stripe balance (Stripe's word) next to what is owed to owners (the ledger),
 * and "Pay out my share" — never more than the balance holds beyond what owners are owed, two-factor login + the
 * password + a reason, audit-logged, one at a time; its status follows Stripe's signed webhooks (an older event can't
 * move it back). The admin dashboard's numbers are real.
 */
class PlatformFinanceTest extends TestCase
{
    use FakesStripeApi, RefreshDatabase;

    private User $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-05-14 10:00:00', 'America/Chicago'));
        $this->admin = User::factory()->admin()->withTwoFactor()->create();
        $this->owner = User::factory()->owner()->create(['first_name' => 'Marcus', 'last_name' => 'Reed']);
        OwnerProfile::factory()->connected()->create(['user_id' => $this->owner->id]);

        // A $1,000 card payment (Stripe kept $30), and $400 of it is the owner's.
        $booking = Booking::factory()->at(CarbonImmutable::parse('2027-05-08 12:00', 'America/Chicago'))
            ->create(['status' => BookingStatus::Completed, 'total_cents' => 100000, 'amount_paid_cents' => 100000]);
        tap((new Payment)->forceFill([
            'booking_id' => $booking->id, 'provider' => 'fake', 'provider_intent_id' => 'pi_fake_1', 'amount_cents' => 100000, 'fee_cents' => 3000,
            'status' => PaymentIntentStatus::Succeeded, 'paid_at' => now(), 'idempotency_key' => (string) Str::uuid(),
        ]))->save();
        app(LedgerService::class)->adjust($this->owner, 40000, 'Owner share', $this->admin, (string) Str::uuid());
    }

    private function useStripe(): void
    {
        $this->fakeStripeApi();
        $this->app->forgetInstance(PayoutGateway::class);
        $this->app->forgetInstance(PaymentGateway::class);
    }

    /** @param  array<string, mixed>  $fields */
    private function payOut(array $fields = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->post(route('admin.finance.payout'), $fields + [
            'amount' => '300.00',
            'reason' => 'Monthly payout of our share.',
            'password' => 'password',
            'dialog' => 'payout-modal',
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    private function sensitiveError(string $field): string
    {
        return (string) session('errors')?->getBag('sensitive')->first($field);
    }

    /** @param  array<string, mixed>  $object */
    private function event(string $id, string $type, array $object): TestResponse
    {
        $payload = json_encode(['id' => $id, 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $time = time();

        return $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$time},v1=".hash_hmac('sha256', "{$time}.{$payload}", 'whsec_x'), 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    public function test_the_share_never_touches_what_owners_are_owed(): void
    {
        $this->assertSame(300, PlatformFinance::payable(new PlatformBalance(1000, 500), 1200)); // what stays covers 1,200
        $this->assertSame(0, PlatformFinance::payable(new PlatformBalance(1000, 0), 1200)); // owners are owed more than there is
        $this->assertSame(1000, PlatformFinance::payable(new PlatformBalance(1000, 5000), 1200)); // only the available part
        $this->assertSame(0, PlatformFinance::payable(new PlatformBalance(0, 5000), 0)); // nothing available yet
    }

    public function test_the_finance_page_shows_the_balance_what_is_owed_and_the_platforms_share(): void
    {
        $this->actingAs($this->owner)->get('/admin/finance')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/finance')->assertForbidden();

        $response = $this->actingAs($this->admin)->get('/admin/finance')->assertOk();
        $position = $response->viewData('position');
        $this->assertSame([97000, 0, 40000, 57000], [$position['balance']->availableCents, $position['balance']->pendingCents, $position['owed']['total'], $position['payable']]);
        $month = $response->viewData('month');
        $this->assertSame([100000, 0, 3000, 40000, 57000, 'May 2027'], [$month['collected'], $month['refunded'], $month['fees'], $month['owners'], $month['platform'], $month['label']]);
        $response->assertSee('$970.00')->assertSee('$400.00')->assertSee('$570.00')->assertSee('Pay out my share')->assertSee('No payouts to your bank yet');

        // A withdrawal being sent is still owed (it's still in the balance); one paid out isn't.
        $payout = app(WithdrawalService::class)->request($this->owner, 10000, (string) Str::uuid());
        $this->assertSame(40000, app(LedgerService::class)->owedToAccounts()['total']);
        app(WithdrawalService::class)->approve($payout, $this->admin, PayoutMethod::Manual, 'Wire 1', 'Paid by wire');
        $this->assertSame(30000, app(LedgerService::class)->owedToAccounts()['total']);
    }

    public function test_pay_out_my_share_needs_two_factor_the_password_and_stays_within_the_share(): void
    {
        $plain = User::factory()->admin()->create();
        $this->payOut([], $plain)->assertRedirect(route('account.two-factor'));
        $this->actingAs($plain)->get('/admin/finance')->assertOk()->assertSee('Paying out your share needs two-factor login');

        $this->payOut(['amount' => '570.01'])->assertSessionHasErrors(['amount'], null, 'sensitive');
        $this->assertStringContainsString('between $1.00 and $570.00', $this->sensitiveError('amount'));
        $this->payOut(['password' => 'wrong-password'])->assertSessionHasErrors(['password'], null, 'sensitive');
        $this->payOut(['amount' => 'abc'])->assertSessionHasErrors(['amount'], null, 'sensitive');
        $this->assertSame(0, PlatformPayout::query()->count());

        $key = (string) Str::uuid();
        $this->payOut(['idempotency_key' => $key])->assertRedirect(route('admin.finance.index').'#platform-payouts')->assertSessionHas('status');
        $this->payOut(['idempotency_key' => $key])->assertHeader('Idempotent-Replayed', 'true');
        $payout = PlatformPayout::query()->sole();
        $this->assertSame([30000, 'fake', PlatformPayoutStatus::Pending, $this->admin->id], [$payout->amount_cents, $payout->provider, $payout->status, $payout->requested_by]);
        $this->assertNotNull($payout->arrival_date);
        $audit = AuditLog::query()->where('action', 'finance.platform_payout')->sole();
        $this->assertSame(['Monthly payout of our share.', 30000, 40000], [$audit->reason, $audit->after['amount_cents'], $audit->after['owed_to_owners_cents']]);

        // What is left: $970 − $300 = $670, of which owners are owed $400.
        $this->payOut(['amount' => '300.00'])->assertSessionHasErrors(['amount'], null, 'sensitive');
        $this->assertStringContainsString('$270.00', $this->sensitiveError('amount'));
        $this->get('/admin/finance')->assertOk()->assertSee('$300.00')->assertSee('Pending');
    }

    public function test_stripe_pays_out_the_share_and_its_webhooks_follow_the_payout(): void
    {
        $this->useStripe();
        $this->stripeAnswers('GET /v1/balance', ['object' => 'balance', 'available' => [['amount' => 200000, 'currency' => 'usd'], ['amount' => 999999, 'currency' => 'eur']], 'pending' => [['amount' => 50000, 'currency' => 'usd']]]);
        $arrives = CarbonImmutable::parse('2027-05-18 00:00:00', 'UTC')->getTimestamp();
        $this->stripeAnswers('POST /v1/payouts', ['id' => 'po_test_1', 'object' => 'payout', 'amount' => 150000, 'currency' => 'usd', 'status' => 'pending', 'arrival_date' => $arrives]);

        $this->actingAs($this->admin)->get('/admin/finance')->assertOk()->assertSee('$2,500.00')->assertSee('$2,000.00 available');
        $this->payOut(['amount' => '1500'])->assertSessionHas('status');
        $payout = PlatformPayout::query()->sole();
        $this->assertSame(['po_test_1', PlatformPayoutStatus::Pending, '2027-05-18'], [$payout->provider_payout_id, $payout->status, $payout->arrival_date->toDateString()]);
        $request = $this->lastStripeRequest('POST /v1/payouts');
        $this->assertSame([150000, 'usd', $payout->ulid], [(int) $request['params']['amount'], $request['params']['currency'], $request['params']['metadata']['platform_payout']]);
        $this->assertSame($payout->idempotency_key, $request['idempotency_key']);
        $this->assertStringStartsWith('platform-payout-', $request['idempotency_key']);
        $this->assertArrayNotHasKey('destination', $request['params']); // the bank is the Stripe Dashboard's, never ours

        $this->event('evt_p1', 'payout.paid', ['id' => 'po_test_1', 'object' => 'payout', 'status' => 'paid', 'arrival_date' => $arrives])->assertOk();
        $this->assertSame(PlatformPayoutStatus::Paid, $payout->fresh()->status);
        $this->event('evt_p0', 'payout.updated', ['id' => 'po_test_1', 'object' => 'payout', 'status' => 'in_transit'])->assertOk(); // older, arriving late
        $this->assertSame(PlatformPayoutStatus::Paid, $payout->fresh()->status);
        $this->event('evt_p2', 'payout.paid', ['id' => 'po_not_ours', 'object' => 'payout', 'status' => 'paid'])->assertOk();
        $this->assertSame(1, PlatformPayout::query()->count());
    }

    public function test_a_refused_or_unreachable_stripe_is_explained_and_nothing_is_paid(): void
    {
        $this->useStripe();
        $this->stripeAnswers('GET /v1/balance', ['object' => 'balance', 'available' => [['amount' => 200000, 'currency' => 'usd']], 'pending' => []]);
        $this->stripeAnswers('POST /v1/payouts', ['error' => ['type' => 'invalid_request_error', 'message' => 'You cannot create manual payouts when automatic payouts are enabled.']], 400);

        $this->payOut()->assertSessionHasErrors(['action'], null, 'sensitive');
        $this->assertStringContainsString('payout schedule is manual', $this->sensitiveError('action'));
        $this->assertSame([PlatformPayoutStatus::Failed, 30000], [PlatformPayout::query()->sole()->status, PlatformPayout::query()->sole()->amount_cents]);
        $this->get('/admin/finance')->assertOk()->assertSee('Failed')->assertSee('automatic payouts are enabled');

        $this->stripeAnswers('GET /v1/balance', ['error' => ['type' => 'api_error', 'message' => 'Down']], 500);
        $response = $this->get('/admin/finance')->assertOk()->assertSee('We could not reach Stripe');
        $this->assertSame(0, $response->viewData('position')['payable']);
        $this->payOut()->assertSessionHasErrors(['action'], null, 'sensitive');
        $this->assertSame(1, PlatformPayout::query()->count());
    }

    public function test_the_admin_dashboard_numbers_are_real(): void
    {
        $tz = 'America/Chicago';
        Booking::factory()->at(CarbonImmutable::parse('2027-05-14 18:00', $tz))->create(); // today, no captain
        Booking::factory()->at(CarbonImmutable::parse('2027-05-17 12:00', $tz))->create(); // in 3 days, no captain
        Booking::factory()->at(CarbonImmutable::parse('2027-05-30 12:00', $tz))->create(); // later this month
        Booking::factory()->at(CarbonImmutable::parse('2027-05-10 12:00', $tz))->create(['status' => BookingStatus::Completed]);
        $cancelled = Booking::factory()->cancelled()->create();
        Refund::factory()->for($cancelled)->create();
        BookingComplaint::factory()->for(Booking::factory()->at(CarbonImmutable::parse('2027-05-12 12:00', $tz))->state(['status' => BookingStatus::Completed]))->create();
        app(WithdrawalService::class)->request($this->owner, 10000, (string) Str::uuid());

        $response = $this->actingAs($this->admin)->get('/admin')->assertOk();
        $stats = $response->viewData('stats');
        $this->assertSame([1, 1, 100000], [$stats['today'], $stats['next7'], $stats['month_gross']]);
        $this->assertSame(['confirmed' => 3, 'completed' => 3, 'cancelled' => 1], $stats['by_status']); // + the setup's paid trip and the reported one
        $actions = collect($response->viewData('actions'))->mapWithKeys(fn ($a) => [$a[1] => $a[2]]);
        $this->assertSame([1, 1, 3, 1], [$actions['Withdrawals to approve'], $actions['Open complaints'], $actions['Trips without a captain'], $actions['Refunds to approve']]);
        $response->assertSee('Marcus Reed')->assertSee('To approve')->assertSee('$1,000')->assertDontSee('PO-9C4T2X')->assertDontSee('demo data until the booking engine');
    }
}
