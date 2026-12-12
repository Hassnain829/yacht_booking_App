<?php

namespace App\Services\Payments;

use App\Models\User;
use App\Support\Payments\BankPayout;
use App\Support\Payments\ConnectedAccount;
use App\Support\Payments\PlatformBalance;
use App\Support\Payments\ProviderEvent;

/**
 * Owner payouts (PLAN 7.1, 7.5, D9): Stripe Connect Express in real use (StripePayoutGateway), FakePayoutGateway for
 * local development and tests (refused in production). Stripe keeps the owner's bank details, identity checks and
 * tax forms; we keep only the account id, its status and the bank's name + last 4 digits.
 *
 * Money only ever moves on the team's approval: an owner's withdrawal is a transfer from the platform's balance to
 * their connected account (7.5); the platform's own share goes to the business bank added in the Stripe Dashboard
 * (D27) — never to an account named by a request.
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

    /**
     * An approved withdrawal: a transfer from the platform's balance to the owner's connected account (7.5). The
     * same idempotency key never transfers twice.
     *
     * @param  array<string, string>  $metadata
     * @return string the transfer's id
     */
    public function transfer(string $accountId, int $amountCents, string $idempotencyKey, array $metadata): string;

    /** The platform's own balance (D27). */
    public function balance(): PlatformBalance;

    /**
     * "Pay out my share" (D27): from the platform's available balance to the business bank set in the Stripe
     * Dashboard. The same idempotency key never pays out twice.
     *
     * @param  array<string, string>  $metadata
     */
    public function payoutToBank(int $amountCents, string $idempotencyKey, array $metadata): BankPayout;
}
