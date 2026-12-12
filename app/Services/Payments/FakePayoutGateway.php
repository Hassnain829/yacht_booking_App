<?php

namespace App\Services\Payments;

use App\Enums\PaymentIntentStatus;
use App\Enums\PayoutMethod;
use App\Enums\PayoutStatus;
use App\Enums\PlatformPayoutStatus;
use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\PlatformPayout;
use App\Models\Refund;
use App\Models\User;
use App\Services\CancellationPolicyService;
use App\Support\Payments\BankPayout;
use App\Support\Payments\ConnectedAccount;
use App\Support\Payments\PlatformBalance;
use App\Support\Payments\ProviderEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Local development and tests without Stripe keys (refused in production): "Connect payouts" comes straight back
 * as if Stripe's form was filled in, and the account is active with a test bank. No money moves: a transfer or a
 * bank payout only gets a test id, and the "Stripe balance" is worked out from our own records (card payments less
 * refunds, card fees, transfers and bank payouts), all of it available at once.
 */
class FakePayoutGateway implements PayoutGateway
{
    public const BANK = 'STRIPE TEST BANK';

    public const LAST4 = '6789';

    public function name(): string
    {
        return 'fake';
    }

    public function createAccount(User $owner): string
    {
        return 'acct_fake_'.Str::lower($owner->ulid);
    }

    public function onboardingUrl(string $accountId, string $refreshUrl, string $returnUrl): string
    {
        return $returnUrl;
    }

    public function dashboardUrl(string $accountId): string
    {
        return route('owner.payouts.index', ['connect' => 'dashboard']);
    }

    public function account(string $accountId): ConnectedAccount
    {
        return new ConnectedAccount($accountId, true, true, true, 0, null, self::BANK, self::LAST4);
    }

    public function parseWebhook(string $payload, ?string $signature): ?ProviderEvent
    {
        return null;
    }

    public function transfer(string $accountId, int $amountCents, string $idempotencyKey, array $metadata): string
    {
        return 'tr_fake_'.Str::lower(Str::ulid());
    }

    public function balance(): PlatformBalance
    {
        $paid = Payment::query()->where('status', PaymentIntentStatus::Succeeded)->get(['amount_cents', 'fee_cents']);
        $collected = (int) $paid->sum('amount_cents');
        $fees = (int) $paid->sum(fn (Payment $payment) => $payment->fee_cents ?? CancellationPolicyService::estimateFee($payment->amount_cents));
        $refunded = (int) Refund::query()->where('status', RefundStatus::Succeeded)->sum('amount_cents');
        $transferred = (int) Payout::query()->where('status', PayoutStatus::Paid)->where('method', PayoutMethod::StripeConnect)->sum('amount_cents');
        $paidOut = (int) PlatformPayout::query()->whereNotIn('status', [PlatformPayoutStatus::Failed, PlatformPayoutStatus::Canceled])->sum('amount_cents');

        return new PlatformBalance(max(0, $collected - $fees - $refunded - $transferred - $paidOut), 0);
    }

    public function payoutToBank(int $amountCents, string $idempotencyKey, array $metadata): BankPayout
    {
        return new BankPayout('po_fake_'.Str::lower(Str::ulid()), PlatformPayoutStatus::Pending, CarbonImmutable::now()->addWeekdays(2)->startOfDay());
    }
}
