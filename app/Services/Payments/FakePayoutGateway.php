<?php

namespace App\Services\Payments;

use App\Models\User;
use App\Support\Payments\ConnectedAccount;
use App\Support\Payments\ProviderEvent;
use Illuminate\Support\Str;

/**
 * Local development and tests without Stripe keys (refused in production): "Connect payouts" comes straight back
 * as if Stripe's form was filled in, and the account is active with a test bank. No money moves.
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
}
