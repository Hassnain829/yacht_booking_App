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
use App\Notifications\NewWithdrawal;
use App\Notifications\WithdrawalRequested;
use App\Services\LedgerService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Phase 7.5 — an owner asks for a withdrawal. Money leaves the platform, so: two-factor login, the password (3-hour
 * window) and a fresh two-factor code every time (a code can't be reused; wrong codes lock it), only the amount is
 * taken from the request, and the server checks the payout account, paused payouts, one open withdrawal at a time,
 * the minimum and the available balance under the owner's row lock. The amount is reserved at once; the owner and the
 * business are emailed. Idempotent and rate limited.
 */
class WithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Local-Test-2026';

    private User $owner;

    private User $admin;

    /** Set when the rules (not the codes) are tested: every request takes this code. */
    private ?string $fixedCode = null;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = User::factory()->owner()->withTwoFactor()->create(['first_name' => 'Marcus', 'password' => self::PASSWORD]);
        OwnerProfile::factory()->connected()->create(['user_id' => $this->owner->id]);
        $this->admin = User::factory()->admin()->create();
        $this->credit($this->owner, 120000); // $1,200 available
    }

    private function credit(User $owner, int $cents): void
    {
        app(LedgerService::class)->adjust($owner, $cents, 'Opening balance', $this->admin, (string) Str::uuid());
    }

    /** The authenticator app's code now (+1 = the next 30-second step, also accepted). */
    private function code(User $user, int $steps = 0): string
    {
        if ($this->fixedCode !== null) {
            return $this->fixedCode;
        }
        $engine = app(Google2FA::class);

        return $engine->oathTotp(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret), $engine->getTimestamp() + $steps);
    }

    /**
     * For tests of the withdrawal rules: a successful check uses up a real code (it can't be used twice), so here one
     * fixed code is always accepted. The real codes are tested on their own below.
     */
    private function acceptFixedCode(): void
    {
        $this->fixedCode = '424242';
        $this->app->instance(TwoFactorAuthenticationProvider::class, new class implements TwoFactorAuthenticationProvider
        {
            public function generateSecretKey()
            {
                return 'TESTSECRETTESTSE';
            }

            public function qrCodeUrl($companyName, $companyEmail, $secret)
            {
                return '';
            }

            public function verify($secret, $code)
            {
                return $code === '424242';
            }
        });
    }

    /** @param  array<string, mixed>  $fields */
    private function withdraw(array $fields = [], ?User $as = null, ?string $key = null): TestResponse
    {
        $as ??= $this->owner;

        return $this->actingAs($as)->postJson('/owner/payouts', $fields + ['amount' => '500.00', 'password' => self::PASSWORD, 'code' => $this->code($as)], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function available(?User $owner = null): int
    {
        return app(LedgerService::class)->balances($owner ?? $this->owner)['available'];
    }

    public function test_guests_customers_and_owners_without_two_factor_cant_withdraw(): void
    {
        $this->postJson('/owner/payouts', ['amount' => '500'], ['Idempotency-Key' => (string) Str::uuid()])->assertUnauthorized();
        $this->withdraw([], User::factory()->withTwoFactor()->create(['password' => self::PASSWORD]))->assertForbidden();
        $plain = User::factory()->owner()->create(['password' => self::PASSWORD]);
        OwnerProfile::factory()->connected()->create(['user_id' => $plain->id]);
        $this->actingAs($plain)->postJson('/owner/payouts', ['amount' => '500', 'password' => self::PASSWORD, 'code' => '123456'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertForbidden()->assertJsonPath('message', 'Turn on two-factor login to continue. It is required for this area.');
        $this->assertSame(0, Payout::query()->count());
    }

    public function test_a_withdrawal_reserves_the_amount_and_emails_the_owner_and_the_business(): void
    {
        $other = User::factory()->owner()->create();
        $response = $this->withdraw(['amount' => '500.50', 'status' => 'paid', 'destination' => 'EVIL BANK', 'payee_id' => $other->id, 'method' => 'manual'])
            ->assertCreated()
            ->assertJsonPath('data.amount_cents', 50050)
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.status_label', 'Requested')
            ->assertJsonPath('data.destination', 'STRIPE TEST BANK •••• 6789')
            ->assertJsonPath('meta.available_cents', 120000 - 50050)
            ->assertJsonMissingPath('data.provider_transfer_id')
            ->assertJsonMissingPath('data.payee_id');

        $payout = Payout::query()->sole();
        $this->assertSame($response->json('data.id'), $payout->ulid);
        $this->assertMatchesRegularExpression('/^PO-[A-Z2-9]{6}$/', $payout->reference);
        $this->assertSame([$this->owner->id, PayoutStatus::Requested, PayoutMethod::StripeConnect, 'fake', 'STRIPE TEST BANK •••• 6789'], [$payout->payee_id, $payout->status, $payout->method, $payout->provider, $payout->destination]);
        $entry = LedgerEntry::query()->where('payout_id', $payout->id)->sole();
        $this->assertSame([LedgerEntryType::Payout, -50050, LedgerEntryStatus::Available], [$entry->type, $entry->amount_cents, $entry->status]);
        $this->assertSame(120000 - 50050, $this->available());
        $this->assertSame(50050, app(LedgerService::class)->balances($this->owner)['in_progress']);
        $this->assertSame(1, AuditLog::query()->where('action', 'payout.requested')->where('user_id', $this->owner->id)->count());
        Notification::assertSentTo($this->owner, WithdrawalRequested::class, fn (WithdrawalRequested $n) => $n->payout->is($payout) && $n->context !== null);
        Notification::assertSentTo(new AnonymousNotifiable, NewWithdrawal::class);

        $this->get('/owner/payouts')->assertOk()->assertSee($payout->reference)->assertSee('is with our team')
            ->assertSee('No other withdrawal in progress');
        $this->get('/owner/earnings')->assertOk()->assertSee('In progress')->assertSee('Withdrawal '.$payout->reference);
    }

    public function test_the_password_and_a_fresh_two_factor_code_are_asked_every_time(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $wrong = $this->code($this->owner) === '000000' ? '111111' : '000000';
        $this->withdraw(['code' => null])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->withdraw(['code' => '12ab56'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->withdraw(['password' => 'wrong-password'])->assertUnprocessable()->assertJsonValidationErrors('password')->assertJsonMissingValidationErrors('code');
        $this->withdraw(['code' => $wrong])->assertUnprocessable()->assertJsonValidationErrors(['code' => 'not correct']);
        $this->assertSame(0, Payout::query()->count());

        $used = $this->code($this->owner);
        $this->withdraw(['code' => $used])->assertCreated();
        app(WithdrawalService::class)->reject(Payout::query()->sole(), $this->admin, 'Testing the code reuse rule.', 'Test');

        // A code that was used can't be used again; the password was confirmed a moment ago, so it isn't asked.
        $this->withdraw(['code' => $used])->assertUnprocessable()->assertJsonValidationErrors(['code' => 'not correct']);
        $next = $this->code($this->owner, 1);
        $this->withdraw(['password' => null, 'code' => $next === $used ? $this->code($this->owner, -1) : $next])->assertCreated();
        $this->assertSame(2, Payout::query()->count());

        $this->travel(4)->hours();
        $this->withdraw(['password' => null, 'code' => $wrong])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_five_wrong_codes_lock_withdrawals_for_a_while(): void
    {
        $wrong = $this->code($this->owner) === '000000' ? '111111' : '000000';
        foreach (range(1, 5) as $attempt) {
            $this->withdraw(['code' => $wrong], key: (string) Str::uuid())->assertUnprocessable()->assertJsonValidationErrors(['code' => 'not correct']);
            $this->travel(13)->seconds(); // stay under the 5-per-minute request limit
        }
        $this->withdraw()->assertUnprocessable()->assertJsonValidationErrors(['code' => 'Too many wrong codes']);
        $this->travel(16)->minutes();
        $this->withdraw()->assertCreated();
    }

    public function test_the_server_checks_the_account_paused_payouts_the_minimum_and_the_balance(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->acceptFixedCode();
        $this->withdraw(['amount' => '49.99'])->assertUnprocessable()->assertJsonValidationErrors(['amount' => 'minimum withdrawal is $50']);
        $this->withdraw(['amount' => '1200.01'])->assertUnprocessable()->assertJsonValidationErrors(['amount' => 'up to $1,200.00']);
        foreach (['abc', '10.123', '-50', '', '99999999'] as $bad) {
            $this->withdraw(['amount' => $bad])->assertUnprocessable()->assertJsonValidationErrors('amount');
        }

        $profile = $this->owner->ownerProfile;
        $profile->forceFill(['payouts_paused' => true, 'payouts_paused_reason' => 'Insurance expired'])->save();
        $this->withdraw()->assertUnprocessable()->assertJsonValidationErrors(['withdrawal' => 'paused']);
        $profile->forceFill(['payouts_paused' => false, 'connect_status' => 'restricted', 'payouts_enabled' => false])->save();
        $this->withdraw()->assertUnprocessable()->assertJsonValidationErrors(['withdrawal' => 'Connect your payout account']);
        $profile->forceFill(['connect_status' => 'active', 'payouts_enabled' => true])->save();

        $poor = User::factory()->owner()->withTwoFactor()->create(['password' => self::PASSWORD]);
        OwnerProfile::factory()->connected()->create(['user_id' => $poor->id]);
        $this->credit($poor, 4000);
        $this->withdraw(['amount' => '40'], $poor)->assertUnprocessable()->assertJsonValidationErrors(['amount' => 'at least $50 available']);

        $this->assertSame(0, Payout::query()->count());
        $this->withdraw(['amount' => '1200'])->assertCreated();
        $this->assertSame(0, $this->available());
        $this->credit($this->owner, 10000);
        $this->withdraw(['amount' => '60'])->assertUnprocessable()->assertJsonValidationErrors(['withdrawal' => 'already have a withdrawal']);
        $this->assertSame(1, Payout::query()->count());
    }

    public function test_the_same_request_twice_makes_one_withdrawal_and_it_is_rate_limited(): void
    {
        $this->acceptFixedCode();
        $key = (string) Str::uuid();
        $code = $this->code($this->owner);
        $first = $this->withdraw(['code' => $code], key: $key)->assertCreated();
        $this->withdraw(['code' => $code], key: $key)->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $first->json('data.id'));
        $this->withdraw(['code' => $code, 'amount' => '600'], key: $key)->assertUnprocessable();
        $this->assertSame(1, Payout::query()->count());
        $this->assertSame(120000 - 50000, $this->available());

        // Without the cache (a restart): the key on the withdrawal itself returns the same one.
        $this->assertSame($first->json('data.id'), app(WithdrawalService::class)->request($this->owner, 50000, $key)->ulid);

        $this->travel(2)->minutes();
        foreach (range(1, 5) as $i) {
            $this->withdraw(['amount' => 'abc'])->assertUnprocessable();
        }
        $this->withdraw(['amount' => 'abc'])->assertTooManyRequests();
    }

    public function test_an_owner_sees_only_their_own_withdrawals(): void
    {
        $this->withdraw()->assertCreated();
        $mine = Payout::query()->sole();
        $other = User::factory()->owner()->withTwoFactor()->create(['password' => self::PASSWORD]);
        OwnerProfile::factory()->connected()->create(['user_id' => $other->id]);

        $this->actingAs($other)->get('/owner/payouts')->assertOk()->assertDontSee($mine->reference)->assertSee('No payouts yet.');
        $this->actingAs($other)->get('/owner/earnings/export')->assertOk()->assertDontSee('Opening balance');
        $csv = $this->actingAs($this->owner)->get('/owner/earnings/export')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->streamedContent();
        $this->assertStringContainsString('"Date (Chicago)",Type,Trip,Description,Status,"Amount (USD)","Available on"', $csv);
        $this->assertStringContainsString('Withdrawal,,"Withdrawal '.$mine->reference.' to STRIPE TEST BANK •••• 6789","In progress",-500.00', $csv);
    }
}
