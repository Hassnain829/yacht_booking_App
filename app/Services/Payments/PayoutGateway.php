<?php

namespace App\Services\Payments;

use App\Models\User;
use App\Support\Payments\ConnectedAccount;
use App\Support\Payments\ProviderEvent;

/**
 * Owner payouts (PLAN 7.1, D9): Stripe Connect Express in real use (StripePayoutGateway), FakePayoutGateway for local
 * development and tests (refused in production). Stripe keeps the owner's bank details, identity checks and tax
 * forms; we keep only the account id, its status and the bank's name + last 4 digits. Transfers come with 7.5.
 */
interface PayoutGateway
{
    /** "stripe" or "fake". */
    public function name(): string;

    /** A new Express account for the owner; the same owner always gets the same one (an idempotency key). */
    public function createAccount(User $owner): string;

    /** A one-time link to Stripe's onboarding form for the account (it expires in minutes). */
    public function onboardingUrl(string $accountId, string $refreshUrl, string $returnUrl): string;

    /** A one-time link into the owner's Express dashboard (bank account, payouts, tax forms). */
    public function dashboardUrl(string $accountId): string;

    /** The account as Stripe sees it now. */
    public function account(string $accountId): ConnectedAccount;

    /** A Connect webhook whose signature checks out (its own secret), or null. */
    public function parseWebhook(string $payload, ?string $signature): ?ProviderEvent;
}
