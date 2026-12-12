<?php

namespace App\Http\Controllers\Owner;

use App\Enums\ConnectStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Requests\Admin\SensitiveActionRequest;
use App\Http\Requests\Owner\PayoutAccountRequest;
use App\Http\Requests\Owner\PayoutStatusRequest;
use App\Http\Requests\Owner\WithdrawalRequest;
use App\Http\Resources\Owner\PayoutAccountResource;
use App\Http\Resources\Owner\PayoutLinkResource;
use App\Http\Resources\Owner\WithdrawalResource;
use App\Models\Payout;
use App\Services\LedgerService;
use App\Services\PayoutAccountService;
use App\Services\SettingsService;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Fluent;
use Illuminate\View\View;

/**
 * Payouts (PLAN §7.6, 7.1, D9): the owner's balances (the ledger, 7.2) and payout account — Stripe Connect Express.
 *
 *  - Connect payouts / Continue setup / Manage on Stripe: JSON POSTs that need two-factor login and the password
 *    (PayoutAccountRequest) and answer with a one-time Stripe link the page opens;
 *  - coming back from Stripe's form (?connect=return) the page asks the server to check with Stripe (a POST —
 *    a GET never changes anything); the account's status is only ever Stripe's word.
 *
 * Withdrawals (7.5, POST /owner/payouts): two-factor login, the password (3-hour window) and a fresh two-factor
 * code (WithdrawalRequest), an idempotency key; WithdrawalService checks the balance, the minimum, the payout account,
 * paused payouts and an open withdrawal. The team approves every one.
 */
class PayoutController extends Controller
{
    public function index(Request $request, LedgerService $ledger, SettingsService $settings, PayoutAccountService $accounts): View
    {
        $owner = $request->user();
        $profile = $accounts->profileOf($owner);
        $status = $profile?->connect_status ?? ConnectStatus::None;
        $balances = $ledger->balances($owner);
        $money = [
            'min_withdrawal_cents' => (int) $settings->get('min_withdrawal_cents', 5000),
            'payout_delay_hours' => (int) $settings->get('payout_delay_hours', 72),
        ];
        $connected = (bool) $profile?->canReceivePayouts();
        $payouts = Payout::query()->of($owner)->latest('requested_at')->latest('id')->limit(50)->get();
        $open = $payouts->first(fn (Payout $payout) => $payout->isOpen());
        $view = new Fluent([
            'two_factor' => $owner->hasEnabledTwoFactorAuthentication(),
            'connect_status' => $status,
            'payout_account' => $connected ? new Fluent([
                'bank' => $profile->payout_bank_name ?? 'Bank account',
                'last4' => $profile->payout_last4 ?? '····',
                'connected_at' => $profile->connected_at ?? $profile->connect_checked_at ?? now(),
            ]) : null,
            'payouts_paused' => $profile?->payouts_paused ? new Fluent([
                'since' => $profile->payouts_paused_at ?? $profile->updated_at,
                'reason' => $profile->payouts_paused_reason ?? 'please contact us',
            ]) : null,
        ]);

        return view('owner.payouts', [
            'profile' => $view,
            'balances' => $balances,
            'payouts' => $payouts,
            'openPayout' => $open,
            'money' => $money,
            'canWithdraw' => $connected && $view->two_factor && ! $view->payouts_paused && $open === null && $balances['available'] >= $money['min_withdrawal_cents'],
            'withdraw' => [
                'url' => route('owner.payouts.store'),
                'password' => SensitiveActionRequest::needsPassword(),
            ],
            'connect' => [
                'start' => route('owner.payouts.connect'),
                'dashboard' => route('owner.payouts.dashboard'),
                'refresh' => route('owner.payouts.refresh'),
                'password' => SensitiveActionRequest::needsPassword(),
                'returning' => in_array($request->query('connect'), ['return', 'refresh'], true) && $profile?->stripe_account_id !== null ? $request->query('connect') : null,
            ],
        ]);
    }

    /** "Request withdrawal": reserved at once, sent when the team approves it. */
    public function store(WithdrawalRequest $request, WithdrawalService $withdrawals, LedgerService $ledger): JsonResponse
    {
        $owner = $request->user();
        $key = (string) ($request->header(EnsureIdempotency::HEADER) ?? $request->input(EnsureIdempotency::INPUT));
        $payout = $withdrawals->request($owner, $request->amountCents(), $key);

        return (new WithdrawalResource($payout))
            ->additional(['meta' => ['available_cents' => $ledger->balances($owner)['available']]])
            ->response()->setStatusCode($payout->wasRecentlyCreated ? 201 : 200);
    }

    /** "Connect payouts" / "Continue setup": a fresh link to Stripe's onboarding form. */
    public function connect(PayoutAccountRequest $request, PayoutAccountService $accounts): PayoutLinkResource
    {
        return new PayoutLinkResource($accounts->onboardingUrl($request->user()));
    }

    /** "Manage on Stripe": the owner's Express dashboard (bank account, payouts, 1099 tax forms). */
    public function dashboard(PayoutAccountRequest $request, PayoutAccountService $accounts): PayoutLinkResource
    {
        return new PayoutLinkResource($accounts->dashboardUrl($request->user()));
    }

    /** Back from Stripe's form: ask Stripe what the account can do now. */
    public function refresh(PayoutStatusRequest $request, PayoutAccountService $accounts): PayoutAccountResource
    {
        return new PayoutAccountResource($accounts->refresh($request->user()));
    }
}
