<?php

namespace Tests\Feature\Phase7;

use App\Enums\ConnectStatus;
use App\Models\AuditLog;
use App\Models\OwnerProfile;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Notifications\PayoutAccountChanged;
use App\Services\Payments\FakePayoutGateway;
use App\Services\Payments\PayoutGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesStripeApi;
use Tests\TestCase;

/**
 * Phase 7.1 — the owner's payout account (Stripe Connect Express). Connecting it or opening its dashboard decides
 * where the owner's money goes, so it needs two-factor login and the password; the account is created once; its
 * status is only ever Stripe's own answer (the server asks — on the return from Stripe's form and for each signed
 * Connect webhook); every change is audit-logged and emailed to the owner.
 */
class PayoutAccountTest extends TestCase
{
    use FakesStripeApi, RefreshDatabase;

    private const PASSWORD = 'Local-Test-2026';

    private const CONNECT_SECRET = 'whsec_connect_test';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = User::factory()->owner()->withTwoFactor()->create(['password' => self::PASSWORD]);
    }

    private function connect(?string $password = self::PASSWORD): TestResponse
    {
        return $this->actingAs($this->owner)->postJson('/owner/payouts/connect', $password === null ? [] : ['password' => $password]);
    }

    /** @return array<string, mixed> an Express account as Stripe sends it */
    private function stripeAccount(string $id, bool $submitted, bool $payouts, string $transfers = 'active', array $due = [], ?string $disabled = null, string $last4 = '6789'): array
    {
        return [
            'id' => $id, 'object' => 'account', 'type' => 'express', 'details_submitted' => $submitted, 'payouts_enabled' => $payouts, 'charges_enabled' => false,
            'capabilities' => ['transfers' => $transfers], 'requirements' => ['currently_due' => $due, 'past_due' => [], 'disabled_reason' => $disabled],
            'external_accounts' => ['object' => 'list', 'data' => [['id' => 'ba_1', 'object' => 'bank_account', 'bank_name' => 'CHASE', 'last4' => $last4, 'default_for_currency' => true]]],
        ];
    }

    private function useStripe(): void
    {
        $this->fakeStripeApi();
        config(['payments.stripe.connect_webhook_secret' => self::CONNECT_SECRET]);
        $this->app->forgetInstance(PayoutGateway::class);
    }

    /** @param  array<string, mixed>  $object */
    private function connectEvent(string $id, string $type, array $object, ?string $account = null, ?string $secret = null): TestResponse
    {
        $payload = json_encode(['id' => $id, 'object' => 'event', 'type' => $type, 'account' => $account ?? $object['id'], 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $time = time();

        return $this->call('POST', '/stripe/connect-webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$time},v1=".hash_hmac('sha256', "{$time}.{$payload}", $secret ?? self::CONNECT_SECRET), 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    public function test_guests_customers_and_owners_without_two_factor_cant_connect(): void
    {
        $this->postJson('/owner/payouts/connect', ['password' => self::PASSWORD])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson('/owner/payouts/connect', ['password' => self::PASSWORD])->assertForbidden();
        $this->actingAs(User::factory()->owner()->create(['password' => self::PASSWORD]))->postJson('/owner/payouts/connect', ['password' => self::PASSWORD])
            ->assertForbidden()->assertJsonPath('message', 'Turn on two-factor login to continue. It is required for this area.');
        $this->actingAs(User::factory()->owner()->create())->get('/owner/payouts')->assertOk()->assertSee('Turn on two-factor login')->assertDontSee('data-payout-link="start"', false);
        $this->assertSame(0, OwnerProfile::query()->whereNotNull('stripe_account_id')->count());
    }

    public function test_the_password_is_asked_and_a_wrong_one_is_refused(): void
    {
        $this->connect(null)->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->connect('wrong-password')->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertNull($this->owner->fresh()->ownerProfile?->stripe_account_id);

        $this->connect()->assertOk();
        $this->connect(null)->assertOk(); // confirmed a moment ago: not asked again within 3 hours
        $this->travel(4)->hours();
        $this->connect(null)->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_connecting_creates_one_account_and_comes_back_active_with_the_test_gateway(): void
    {
        $url = $this->connect()->assertOk()->json('data.url');
        $this->assertSame(route('owner.payouts.index', ['connect' => 'return']), $url);
        $this->connect()->assertOk(); // a double click: still one account
        $profile = $this->owner->fresh()->ownerProfile;
        $this->assertSame('acct_fake_'.strtolower($this->owner->ulid), $profile->stripe_account_id);
        $this->assertSame(ConnectStatus::Pending, $profile->connect_status);
        $this->assertSame(1, AuditLog::query()->where('action', 'payouts.account_created')->count());
        Notification::assertSentToTimes($this->owner, PayoutAccountChanged::class, 1);

        $this->get('/owner/payouts?connect=return')->assertOk()->assertSee('Checking your account with Stripe');
        $this->postJson('/owner/payouts/connect/refresh')->assertOk()
            ->assertExactJson(['data' => ['status' => 'active', 'label' => 'Active', 'payouts_enabled' => true, 'bank' => FakePayoutGateway::BANK.' •••• 6789']]);
        $profile->refresh();
        $this->assertTrue($profile->canReceivePayouts());
        $this->assertNotNull($profile->connected_at);
        Notification::assertSentTo($this->owner, PayoutAccountChanged::class, fn ($n) => $n->kind === PayoutAccountChanged::CONNECTED);
        $this->get('/owner/payouts')->assertOk()->assertSeeText(FakePayoutGateway::BANK.' •••• 6789')->assertSee('Manage on Stripe');
        $this->actingAs($this->owner->fresh())->get('/owner')->assertOk()->assertDontSee('Incomplete'); // a new request loads the user again

        $this->postJson('/owner/payouts/stripe-dashboard', [])->assertOk()->assertJsonPath('data.url', route('owner.payouts.index', ['connect' => 'dashboard']));
        $this->assertSame(1, AuditLog::query()->where('action', 'payouts.dashboard_opened')->count());
    }

    public function test_the_dashboard_link_needs_a_finished_account(): void
    {
        $this->actingAs($this->owner)->postJson('/owner/payouts/stripe-dashboard', ['password' => self::PASSWORD])->assertUnprocessable()->assertJsonValidationErrors('payouts');
        OwnerProfile::factory()->create(['user_id' => $this->owner->id, 'stripe_account_id' => 'acct_half', 'connect_status' => ConnectStatus::Pending]);
        $this->actingAs($this->owner)->postJson('/owner/payouts/stripe-dashboard', [])->assertUnprocessable()->assertJsonPath('errors.payouts.0', 'Finish setting up payouts on Stripe first.');
    }

    public function test_nothing_in_the_request_can_set_the_account_or_its_status(): void
    {
        $this->actingAs($this->owner)->postJson('/owner/payouts/connect', ['password' => self::PASSWORD, 'stripe_account_id' => 'acct_attacker', 'connect_status' => 'active', 'payouts_enabled' => true])->assertOk();
        $this->postJson('/owner/payouts/connect/refresh', ['status' => 'active', 'account' => 'acct_attacker'])->assertOk();
        $this->assertSame('acct_fake_'.strtolower($this->owner->ulid), $this->owner->fresh()->ownerProfile->stripe_account_id);
    }

    public function test_the_payout_endpoints_are_rate_limited(): void
    {
        RateLimiter::clear('payout-account');
        foreach (range(1, 6) as $i) {
            $this->connect('wrong-password')->assertUnprocessable();
        }
        $this->connect()->assertTooManyRequests();
    }

    public function test_stripe_accounts_are_created_with_the_owners_idempotency_key_and_read_back_from_stripe(): void
    {
        $this->useStripe();
        $this->stripeAnswers('POST /v1/accounts', $this->stripeAccount('acct_123', false, false, 'inactive'));
        $this->stripeAnswers('POST /v1/account_links', ['object' => 'account_link', 'url' => 'https://connect.stripe.com/setup/e/acct_123/abc']);

        $this->connect()->assertOk()->assertJsonPath('data.url', 'https://connect.stripe.com/setup/e/acct_123/abc');
        $create = $this->lastStripeRequest('POST /v1/accounts');
        $this->assertSame(['express', 'US', $this->owner->email, 'true', 'connect-account-'.$this->owner->ulid], [$create['params']['type'], $create['params']['country'], $create['params']['email'], (string) $create['params']['capabilities']['transfers']['requested'], $create['idempotency_key']]);
        $link = $this->lastStripeRequest('POST /v1/account_links');
        $this->assertSame(['acct_123', 'account_onboarding', route('owner.payouts.index', ['connect' => 'return'])], [$link['params']['account'], $link['params']['type'], $link['params']['return_url']]);

        // Stripe still checking the details → pending; then it asks for more → restricted (the owner is emailed).
        $this->stripeAnswers('GET /v1/accounts/acct_123', $this->stripeAccount('acct_123', true, false, 'pending', [], 'requirements.pending_verification'));
        $this->postJson('/owner/payouts/connect/refresh')->assertOk()->assertJsonPath('data.status', 'pending');
        $this->stripeAnswers('GET /v1/accounts/acct_123', $this->stripeAccount('acct_123', true, false, 'inactive', ['individual.verification.document'], 'requirements.past_due'));
        $this->postJson('/owner/payouts/connect/refresh')->assertOk()->assertJsonPath('data.status', 'restricted');
        Notification::assertSentTo($this->owner, PayoutAccountChanged::class, fn ($n) => $n->kind === PayoutAccountChanged::RESTRICTED);
        $this->get('/owner/payouts')->assertSee('Finish on Stripe');

        // Stripe can't be reached: a calm message, never its details.
        $this->stripeAnswers('GET /v1/accounts/acct_123', ['error' => ['type' => 'api_error', 'message' => 'Internal secret detail']], 500);
        $this->postJson('/owner/payouts/connect/refresh')->assertUnprocessable()->assertJsonPath('errors.payouts.0', 'We could not reach Stripe. Please try again in a minute.')->assertDontSee('secret detail');
    }

    public function test_connect_webhooks_are_signed_stored_once_and_read_the_account_again_from_stripe(): void
    {
        $this->useStripe();
        OwnerProfile::factory()->create(['user_id' => $this->owner->id, 'stripe_account_id' => 'acct_777', 'connect_status' => ConnectStatus::Pending]);
        $stale = $this->stripeAccount('acct_777', false, false, 'inactive'); // what the (late) event carries
        $this->stripeAnswers('GET /v1/accounts/acct_777', $this->stripeAccount('acct_777', true, true)); // what Stripe says now

        $this->connectEvent('evt_c1', 'account.updated', $stale, secret: 'whsec_wrong')->assertStatus(400);
        $this->connectEvent('evt_c1', 'account.updated', $stale)->assertOk();
        $profile = $this->owner->fresh()->ownerProfile;
        $this->assertSame([ConnectStatus::Active, true, 'CHASE', '6789'], [$profile->connect_status, $profile->payouts_enabled, $profile->payout_bank_name, $profile->payout_last4]);
        $this->assertSame('stripe-connect', WebhookEvent::query()->where('event_id', 'evt_c1')->value('provider'));

        $requests = count($this->stripeRequests);
        $this->connectEvent('evt_c1', 'account.updated', $stale)->assertOk()->assertSee('Already handled'); // a replay asks nothing
        $this->assertCount($requests, $this->stripeRequests);

        // The bank changes → the owner is emailed; an account that isn't ours is ignored.
        $this->stripeAnswers('GET /v1/accounts/acct_777', $this->stripeAccount('acct_777', true, true, last4: '1111'));
        $this->connectEvent('evt_c2', 'account.external_account.updated', ['id' => 'ba_2', 'object' => 'bank_account', 'account' => 'acct_777', 'last4' => '1111'], 'acct_777')->assertOk();
        Notification::assertSentTo($this->owner, PayoutAccountChanged::class, fn ($n) => $n->kind === PayoutAccountChanged::BANK_CHANGED && str_contains((string) $n->bank, '1111'));
        $this->connectEvent('evt_c3', 'account.updated', $this->stripeAccount('acct_someone_else', true, true))->assertOk();
        $this->assertSame(2, AuditLog::query()->where('action', 'payouts.account_updated')->count());

        // The account left our platform: payouts stop at once.
        $this->connectEvent('evt_c4', 'account.application.deauthorized', ['id' => 'ca_1', 'object' => 'application'], 'acct_777')->assertOk();
        $this->assertFalse($this->owner->fresh()->ownerProfile->canReceivePayouts());
    }

    public function test_the_connect_webhook_needs_no_csrf_token_but_refuses_the_payment_webhooks_secret(): void
    {
        $this->useStripe();
        config(['payments.stripe.webhook_secret' => 'whsec_payments']);
        $this->connectEvent('evt_x', 'account.updated', $this->stripeAccount('acct_1', true, true), secret: 'whsec_payments')->assertStatus(400);
        $this->postJson('/stripe/connect-webhook', ['id' => 'evt_y', 'type' => 'account.updated'])->assertStatus(400);
    }
}
