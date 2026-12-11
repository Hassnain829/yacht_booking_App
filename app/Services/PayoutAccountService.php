<?php

namespace App\Services;

use App\Enums\ConnectStatus;
use App\Models\OwnerProfile;
use App\Models\User;
use App\Notifications\PayoutAccountChanged;
use App\Notifications\SecurityContext;
use App\Services\Payments\PayoutGateway;
use App\Support\Payments\ConnectedAccount;
use App\Support\Payments\ProviderEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Stripe\Exception\ApiErrorException;

/**
 * The owner's payout account (PLAN 7.1, D9): Stripe Connect Express.
 *
 *  - "Connect payouts" creates the owner's account once (the row is locked, and Stripe's idempotency key is the
 *    owner's: a double click or a retry never makes a second one) and returns a one-time link to Stripe's form;
 *  - what the account can do is only ever Stripe's own answer — asked by our server when the owner comes back from
 *    the form, and again for every signed Connect webhook (events can come out of order, so we never trust an old
 *    event's copy) — never anything the browser sends;
 *  - every change is audit-logged, and the owner is emailed when setup starts (with the device and IP), when
 *    payouts are connected, when the bank changes and when Stripe needs more information.
 */
final class PayoutAccountService
{
    public const WEBHOOK_EVENTS = [
        'account.updated', 'account.application.deauthorized', 'capability.updated',
        'account.external_account.created', 'account.external_account.updated', 'account.external_account.deleted',
    ];

    public function __construct(private PayoutGateway $gateway, private AuditService $audit) {}

    /**
     * "Connect payouts" / "Continue setup": a fresh link to Stripe's form for the owner's account (created once).
     *
     * @throws ValidationException on `payouts` when Stripe can't be reached
     */
    public function onboardingUrl(User $owner): string
    {
        $context = SecurityContext::fromRequest();

        return $this->talkingToStripe(function () use ($owner, $context): string {
            $accountId = DB::transaction(function () use ($owner, $context): string {
                $profile = $this->lockedProfile($owner);
                if ($profile->stripe_account_id !== null) {
                    return $profile->stripe_account_id;
                }
                $accountId = $this->gateway->createAccount($owner);
                $profile->forceFill([
                    'stripe_account_id' => $accountId,
                    'connect_status' => ConnectStatus::Pending,
                    'payouts_enabled' => false,
                    'connect_checked_at' => now(),
                ])->save();
                $this->audit->record('payouts.account_created', $owner, [], ['provider' => $this->gateway->name()], null, $owner);
                DB::afterCommit(fn () => $owner->notify(new PayoutAccountChanged(PayoutAccountChanged::STARTED, context: $context)));

                return $accountId;
            });

            return $this->gateway->onboardingUrl(
                $accountId,
                route('owner.payouts.index', ['connect' => 'refresh']),
                route('owner.payouts.index', ['connect' => 'return']),
            );
        });
    }

    /**
     * A one-time link into the owner's Express dashboard (bank, payouts, 1099 tax forms). Stripe lets the owner in
     * without its own login, so the route asks for 2FA and the password first.
     *
     * @throws ValidationException on `payouts` when the owner hasn't finished Stripe's form, or Stripe can't be reached
     */
    public function dashboardUrl(User $owner): string
    {
        $profile = $this->profileOf($owner);
        if ($profile?->stripe_account_id === null || ! in_array($profile->connect_status, [ConnectStatus::Active, ConnectStatus::Restricted], true)) {
            throw ValidationException::withMessages(['payouts' => 'Finish setting up payouts on Stripe first.']);
        }

        return $this->talkingToStripe(function () use ($owner, $profile): string {
            $url = $this->gateway->dashboardUrl((string) $profile->stripe_account_id);
            $this->audit->record('payouts.dashboard_opened', $owner, [], [], null, $owner);

            return $url;
        });
    }

    /**
     * Ask Stripe about the owner's account now and keep its answer (the return from Stripe's form).
     *
     * @throws ValidationException on `payouts` when Stripe can't be reached
     */
    public function refresh(User $owner): ?OwnerProfile
    {
        $profile = $this->profileOf($owner);
        if ($profile?->stripe_account_id === null) {
            return $profile;
        }

        return $this->talkingToStripe(fn () => $this->sync($profile));
    }

    /** A signed Connect webhook: the account it names, if it is one of ours, is asked about again. */
    public function syncFromWebhook(ProviderEvent $event): void
    {
        if ($event->account === null || ! in_array($event->type, self::WEBHOOK_EVENTS, true)) {
            return;
        }
        $profile = OwnerProfile::query()->where('stripe_account_id', $event->account)->first();
        if ($profile === null) {
            return;
        }
        if ($event->type === 'account.application.deauthorized') {
            $this->cutOff($profile); // the account left our platform: Stripe won't answer about it any more

            return;
        }
        $this->sync($profile);
    }

    private function sync(OwnerProfile $profile): OwnerProfile
    {
        $account = $this->gateway->account((string) $profile->stripe_account_id);
        if ($account->id !== $profile->stripe_account_id) {
            throw new RuntimeException('Stripe answered about another account.');
        }

        return $this->apply($profile, $account);
    }

    private function apply(OwnerProfile $profile, ConnectedAccount $account): OwnerProfile
    {
        $news = [];
        $profile = DB::transaction(function () use ($profile, $account, &$news): OwnerProfile {
            $profile = OwnerProfile::query()->whereKey($profile->getKey())->lockForUpdate()->firstOrFail();
            $status = $account->status();
            $before = $this->snapshot($profile);
            $bankName = $account->bankName ?? $profile->payout_bank_name;
            $last4 = $account->bankLast4 ?? $profile->payout_last4;
            $bankChanged = $profile->payout_last4 !== null && $account->bankLast4 !== null
                && ($profile->payout_last4 !== $account->bankLast4 || $profile->payout_bank_name !== $account->bankName);

            if ($status === ConnectStatus::Active && $profile->connected_at === null) {
                $news[] = PayoutAccountChanged::CONNECTED;
            } elseif ($bankChanged) {
                $news[] = PayoutAccountChanged::BANK_CHANGED;
            }
            if ($status === ConnectStatus::Restricted && $profile->connect_status !== ConnectStatus::Restricted) {
                $news[] = PayoutAccountChanged::RESTRICTED;
            }

            $profile->forceFill([
                'connect_status' => $status,
                'payouts_enabled' => $account->payoutsEnabled,
                'payout_bank_name' => $bankName,
                'payout_last4' => $last4,
                'connect_requirements_due' => min($account->requirementsDue, 65535),
                'connect_disabled_reason' => $account->disabledReason,
                'connect_checked_at' => now(),
                'connected_at' => $profile->connected_at ?? ($status === ConnectStatus::Active ? now() : null),
            ])->save();

            $after = $this->snapshot($profile);
            if ($before !== $after) {
                $this->audit->record('payouts.account_updated', $profile->user, array_diff_assoc($before, $after), array_diff_assoc($after, $before));
            }

            return $profile;
        });

        if ($news !== []) {
            $owner = $profile->user;
            $bank = $profile->payout_last4 ? trim($profile->payout_bank_name.' •••• '.$profile->payout_last4) : null;
            DB::afterCommit(function () use ($owner, $news, $bank) {
                foreach ($news as $kind) {
                    $owner?->notify(new PayoutAccountChanged($kind, $bank));
                }
            });
        }

        return $profile;
    }

    private function cutOff(OwnerProfile $profile): void
    {
        DB::transaction(function () use ($profile): void {
            $profile = OwnerProfile::query()->whereKey($profile->getKey())->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($profile);
            $profile->forceFill(['connect_status' => ConnectStatus::Restricted, 'payouts_enabled' => false, 'connect_disabled_reason' => 'platform.deauthorized', 'connect_checked_at' => now()])->save();
            $this->audit->record('payouts.account_updated', $profile->user, $before, $this->snapshot($profile));
        });
    }

    /** @return array<string, string> what the audit log compares */
    private function snapshot(OwnerProfile $profile): array
    {
        return [
            'connect_status' => (string) $profile->connect_status?->value,
            'payouts_enabled' => $profile->payouts_enabled ? 'yes' : 'no',
            'bank' => trim(($profile->payout_bank_name ?? '').' '.($profile->payout_last4 ?? '')),
            'requirements_due' => (string) $profile->connect_requirements_due,
            'disabled_reason' => (string) $profile->connect_disabled_reason,
        ];
    }

    /** The owner's profile as it is in the database now (never a copy cached on the user). */
    public function profileOf(User $owner): ?OwnerProfile
    {
        return OwnerProfile::query()->where('user_id', $owner->getKey())->first();
    }

    /** The owner's profile row, locked (made now for an owner who has none yet). */
    private function lockedProfile(User $owner): OwnerProfile
    {
        $profile = OwnerProfile::query()->where('user_id', $owner->getKey())->lockForUpdate()->first();
        if ($profile === null) {
            $profile = (new OwnerProfile)->forceFill(['user_id' => $owner->getKey()]);
            $profile->save();
        }

        return $profile;
    }

    /**
     * Stripe errors become a calm message on `payouts`; the details go to the log, never to the browser.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function talkingToStripe(callable $call, string $message = 'We could not reach Stripe. Please try again in a minute.'): mixed
    {
        try {
            return $call();
        } catch (ApiErrorException $exception) {
            Log::warning('Stripe Connect call failed', ['error' => $exception->getMessage(), 'code' => $exception->getStripeCode()]);

            throw ValidationException::withMessages(['payouts' => $message]);
        }
    }
}
