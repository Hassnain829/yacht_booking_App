<?php

namespace App\Services\Payments;

use App\Models\User;
use App\Support\Payments\ConnectedAccount;
use App\Support\Payments\ProviderEvent;
use Stripe\Account;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\StripeObject;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Stripe Connect Express (PLAN 7.1, D9). The owner fills in Stripe's own hosted form (identity, bank, tax details):
 * none of it passes through our server. The account takes transfers only — guests pay the platform, and the owner's
 * earnings are transferred to them when the team approves a withdrawal (7.5). Stripe pays the bank on its schedule
 * and keeps the 1099 forms (the Express dashboard).
 *
 * Connect events arrive on their own webhook endpoint, signed with its own secret.
 */
class StripePayoutGateway implements PayoutGateway
{
    public function __construct(
        private StripeClient $stripe,
        private ?string $webhookSecret,
    ) {}

    public function name(): string
    {
        return 'stripe';
    }

    public function createAccount(User $owner): string
    {
        return $this->stripe->accounts->create([
            'type' => 'express',
            'country' => 'US',
            'email' => $owner->email,
            'capabilities' => ['transfers' => ['requested' => true]],
            'metadata' => ['owner' => $owner->ulid],
        ], ['idempotency_key' => 'connect-account-'.$owner->ulid])->id;
    }

    public function onboardingUrl(string $accountId, string $refreshUrl, string $returnUrl): string
    {
        return $this->stripe->accountLinks->create([
            'account' => $accountId,
            'refresh_url' => $refreshUrl,
            'return_url' => $returnUrl,
            'type' => 'account_onboarding',
        ])->url;
    }

    public function dashboardUrl(string $accountId): string
    {
        return $this->stripe->accounts->createLoginLink($accountId)->url;
    }

    public function account(string $accountId): ConnectedAccount
    {
        return $this->toAccount($this->stripe->accounts->retrieve($accountId));
    }

    public function parseWebhook(string $payload, ?string $signature): ?ProviderEvent
    {
        if ($signature === null || $this->webhookSecret === null || $this->webhookSecret === '') {
            return null;
        }
        try {
            $event = Webhook::constructEvent($payload, $signature, $this->webhookSecret);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return null;
        }
        $object = $event->data->object ?? null;
        $data = $object instanceof StripeObject ? $object->toArray() : [];
        $account = $event->account ?? ($object instanceof Account ? $object->id : ($data['account'] ?? null));

        return new ProviderEvent($event->id, $event->type, null, $event->toArray(), $data, is_string($account) ? $account : null);
    }

    private function toAccount(Account $account): ConnectedAccount
    {
        $requirements = $account->requirements ?? null;
        $due = count((array) ($requirements->currently_due ?? [])) + count((array) ($requirements->past_due ?? []));
        $bank = collect($account->external_accounts->data ?? [])->first(fn ($item) => ($item->default_for_currency ?? false) === true)
            ?? ($account->external_accounts->data[0] ?? null);
        $last4 = is_string($bank->last4 ?? null) && preg_match('/^\d{4}$/', $bank->last4) === 1 ? $bank->last4 : null;
        $bankName = is_string($bank->bank_name ?? null) ? mb_substr($bank->bank_name, 0, 60) : (is_string($bank->brand ?? null) ? mb_substr($bank->brand, 0, 60) : null);

        return new ConnectedAccount(
            id: $account->id,
            detailsSubmitted: (bool) ($account->details_submitted ?? false),
            payoutsEnabled: (bool) ($account->payouts_enabled ?? false),
            transfersActive: ($account->capabilities->transfers ?? null) === 'active',
            requirementsDue: $due,
            disabledReason: is_string($requirements->disabled_reason ?? null) ? mb_substr($requirements->disabled_reason, 0, 60) : null,
            bankName: $bankName,
            bankLast4: $last4,
        );
    }
}
