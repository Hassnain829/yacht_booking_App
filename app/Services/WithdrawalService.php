<?php

namespace App\Services;

use App\Enums\LedgerAccount;
use App\Enums\PayoutMethod;
use App\Enums\PayoutStatus;
use App\Models\Captain;
use App\Models\OwnerProfile;
use App\Models\Payout;
use App\Models\User;
use App\Notifications\CaptainPayChanged;
use App\Notifications\NewWithdrawal;
use App\Notifications\OwnerPayoutsChanged;
use App\Notifications\SecurityContext;
use App\Notifications\WithdrawalRequested;
use App\Notifications\WithdrawalUpdated;
use App\Services\Payments\PayoutGateway;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\RateLimitException;
use Throwable;

/**
 * Withdrawals and the team's payout controls (PLAN §7.6, 7.5, D9, D26) — the only way a payout is asked for, decided
 * or sent, an owner's payouts are paused, or a balance is adjusted.
 *
 *  - request (the owner: two-factor login, the password and a fresh two-factor code are checked before this): under
 *    the owner's profile row lock — payouts connected and not paused, no other withdrawal open, at least the minimum
 *    (Settings), at most the available balance. The amount is reserved in the ledger in the same transaction.
 *  - approve (the admin; a reason + the password): by Stripe Connect transfer, or by a bank transfer the admin made
 *    (the manual fallback, D26). Refused while the owner's payouts are paused or their balance is below zero.
 *  - send: the transfer, with a key per attempt. No answer from Stripe (a network error) → it stays "sending" and
 *    the same key is sent again (by the admin's retry or the nightly reconcile) — never two transfers. Stripe refused
 *    it → "failed", kept reserved for the admin: retry (the next key), hold or reject.
 *  - hold / reject (a note the owner reads); reject gives the amount back to the available balance.
 *  - pause / resume an owner's payouts; adjust an owner's balance (+ / −, available at once).
 *  - captains (8.4, D31): the team pays a captain by bank transfer and records it here (a payout that is paid at once,
 *    under the captain's row lock, never more than they are owed); adjust a captain's balance. Captains don't ask
 *    for withdrawals and we never store their bank details.
 *
 * Every step is audit-logged and the owner is emailed.
 */
final class WithdrawalService
{
    public function __construct(
        private LedgerService $ledger,
        private PayoutGateway $gateway,
        private SettingsService $settings,
        private AuditService $audit,
        private RefundService $mail,
    ) {}

    /**
     * The owner asks for a withdrawal. The same idempotency key returns the same withdrawal.
     *
     * @throws ValidationException on `amount` or `withdrawal`
     */
    public function request(User $owner, int $amountCents, string $idempotencyKey, ?SecurityContext $context = null): Payout
    {
        $context ??= SecurityContext::fromRequest();
        $existing = Payout::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            if ((int) $existing->payee_id !== (int) $owner->getKey() || $existing->amount_cents !== $amountCents) {
                throw ValidationException::withMessages(['withdrawal' => 'This request was already sent. Please refresh the page and try again.']);
            }

            return $existing;
        }

        return DB::transaction(function () use ($owner, $amountCents, $idempotencyKey, $context): Payout {
            $profile = OwnerProfile::query()->where('user_id', $owner->getKey())->lockForUpdate()->first();
            if ($profile === null || ! $profile->canReceivePayouts()) {
                throw ValidationException::withMessages(['withdrawal' => 'Connect your payout account before you withdraw.']);
            }
            if ($profile->payouts_paused) {
                throw ValidationException::withMessages(['withdrawal' => 'Your payouts are paused by our team. Please contact us.']);
            }
            if (Payout::query()->of($owner)->whereIn('status', PayoutStatus::open())->exists()) {
                throw ValidationException::withMessages(['withdrawal' => 'You already have a withdrawal with our team. You can ask for the next one once it is sent.']);
            }
            $min = $this->minimumCents();
            $available = $this->ledger->balances($owner)['available'];
            if ($available < $min) {
                throw ValidationException::withMessages(['amount' => 'You need at least '.Money::format($min, 'never').' available to withdraw.']);
            }
            if ($amountCents < $min) {
                throw ValidationException::withMessages(['amount' => 'The minimum withdrawal is '.Money::format($min, 'never').'.']);
            }
            if ($amountCents > $available) {
                throw ValidationException::withMessages(['amount' => 'You can withdraw up to '.Money::format($available, 'always').'.']);
            }

            $payout = (new Payout)->forceFill([
                'reference' => Payout::newReference(),
                'payee_type' => LedgerAccount::Owner,
                'payee_id' => $owner->getKey(),
                'amount_cents' => $amountCents,
                'method' => PayoutMethod::StripeConnect,
                'status' => PayoutStatus::Requested,
                'destination' => mb_substr(trim(($profile->payout_bank_name ?? 'Bank account').' •••• '.($profile->payout_last4 ?? '····')), 0, 80),
                'provider' => $this->gateway->name(),
                'idempotency_key' => $idempotencyKey,
                'requested_at' => CarbonImmutable::now(),
            ]);
            $payout->save();
            $this->ledger->reserveWithdrawal($payout, $owner);
            $this->audit->record('payout.requested', $payout, [], ['reference' => $payout->reference, 'amount_cents' => $amountCents, 'destination' => $payout->destination], null, $owner);

            DB::afterCommit(fn () => $owner->notify(new WithdrawalRequested($payout, $context)));
            $this->mail->notifyBusiness(new NewWithdrawal($payout));

            return $payout;
        });
    }

    /**
     * The admin approves a withdrawal: a Stripe transfer (sent right after), or a bank transfer they made already.
     *
     * @throws ValidationException on the "sensitive" bag (`action`)
     */
    public function approve(Payout $payout, User $admin, PayoutMethod $method, ?string $manualReference, string $reason): Payout
    {
        $payout = DB::transaction(function () use ($payout, $admin, $method, $manualReference, $reason): Payout {
            [$profile, $payout] = $this->lock($payout);
            if (! in_array($payout->status, [PayoutStatus::Requested, PayoutStatus::OnHold], true)) {
                throw $this->refused('This withdrawal was decided already.');
            }
            $this->ensureCanPay($payout, $profile, $method);
            $before = ['status' => $payout->status->value];

            if ($method === PayoutMethod::Manual) {
                $payout->forceFill([
                    'method' => PayoutMethod::Manual,
                    'status' => PayoutStatus::Paid,
                    'manual_reference' => $manualReference,
                    'reviewed_at' => CarbonImmutable::now(),
                    'reviewed_by' => $admin->getKey(),
                    'paid_at' => CarbonImmutable::now(),
                ])->save();
                $this->ledger->settleWithdrawal($payout);
                $this->audit->record('payout.paid_manually', $payout, $before, ['status' => PayoutStatus::Paid->value, 'method' => PayoutMethod::Manual->value, 'manual_reference' => $manualReference, 'amount_cents' => $payout->amount_cents], $reason, $admin);
                $this->tellOwner($payout, WithdrawalUpdated::PAID);

                return $payout;
            }

            $payout->forceFill([
                'method' => PayoutMethod::StripeConnect,
                'status' => PayoutStatus::Processing,
                'provider' => $this->gateway->name(),
                'attempts' => $payout->attempts + 1,
                'failure_reason' => null,
                'reviewed_at' => CarbonImmutable::now(),
                'reviewed_by' => $admin->getKey(),
            ])->save();
            $this->audit->record('payout.approved', $payout, $before, ['status' => PayoutStatus::Processing->value, 'method' => PayoutMethod::StripeConnect->value, 'amount_cents' => $payout->amount_cents], $reason, $admin);

            return $payout;
        });

        return $payout->status === PayoutStatus::Processing ? $this->send($payout) : $payout;
    }

    /**
     * Send a withdrawal that is being sent: the Stripe transfer for its current attempt (the same key every time).
     * Called after the approval (and a retry) commits, and by the nightly reconcile for one Stripe never answered.
     */
    public function send(Payout $payout): Payout
    {
        $payout->refresh();
        if ($payout->status !== PayoutStatus::Processing || $payout->provider_transfer_id !== null) {
            return $payout;
        }
        $accountId = OwnerProfile::query()->where('user_id', $payout->payee_id)->value('stripe_account_id');
        if (! is_string($accountId) || $accountId === '') {
            return $this->markFailed($payout, 'The owner has no Stripe payout account.');
        }

        try {
            $transferId = $this->gateway->transfer($accountId, $payout->amount_cents, $this->transferKey($payout), [
                'payout' => $payout->reference,
                'payout_ulid' => $payout->ulid,
                'owner' => (string) $payout->payee?->ulid,
            ]);
        } catch (Throwable $exception) {
            if (! $this->providerRefused($exception)) {
                // No clear answer (network, Stripe busy): it may have gone through. Keep it "sending"; the same key is
                // sent again later, and Stripe answers with the first result instead of transferring twice.
                Log::warning('Withdrawal transfer: no answer from the provider', ['payout' => $payout->ulid, 'error' => $exception->getMessage()]);

                return $payout;
            }
            Log::warning('Withdrawal transfer refused', ['payout' => $payout->ulid, 'error' => $exception->getMessage()]);

            return $this->markFailed($payout, 'Stripe refused the transfer: '.$exception->getMessage());
        }

        return DB::transaction(function () use ($payout, $transferId): Payout {
            $payout = Payout::query()->whereKey($payout->getKey())->lockForUpdate()->firstOrFail();
            if ($payout->status !== PayoutStatus::Processing) {
                return $payout;
            }
            $payout->forceFill(['status' => PayoutStatus::Paid, 'provider_transfer_id' => $transferId, 'paid_at' => CarbonImmutable::now(), 'failure_reason' => null])->save();
            $this->ledger->settleWithdrawal($payout);
            $this->audit->record('payout.sent', $payout, ['status' => PayoutStatus::Processing->value], ['status' => PayoutStatus::Paid->value, 'transfer' => $transferId, 'amount_cents' => $payout->amount_cents]);
            $this->tellOwner($payout, WithdrawalUpdated::PAID);

            return $payout;
        });
    }

    /**
     * Send again: a failed withdrawal gets a new attempt (Stripe refused the last one, so nothing was sent); one that
     * Stripe never answered is sent again with the same key.
     *
     * @throws ValidationException on the "sensitive" bag (`action`)
     */
    public function retry(Payout $payout, User $admin, string $reason): Payout
    {
        $payout = DB::transaction(function () use ($payout, $admin, $reason): Payout {
            [$profile, $payout] = $this->lock($payout);
            if ($payout->status === PayoutStatus::Failed) {
                $this->ensureCanPay($payout, $profile, PayoutMethod::StripeConnect);
                $payout->forceFill(['status' => PayoutStatus::Processing, 'attempts' => $payout->attempts + 1, 'failure_reason' => null, 'reviewed_at' => CarbonImmutable::now(), 'reviewed_by' => $admin->getKey()])->save();
            } elseif ($payout->status !== PayoutStatus::Processing || $payout->provider_transfer_id !== null) {
                throw $this->refused('Only a withdrawal that failed or is still being sent can be sent again.');
            }
            $this->audit->record('payout.retried', $payout, [], ['attempt' => $payout->attempts, 'amount_cents' => $payout->amount_cents], $reason, $admin);

            return $payout;
        });

        return $this->send($payout);
    }

    /**
     * @throws ValidationException on the "sensitive" bag (`action`)
     */
    public function hold(Payout $payout, User $admin, string $note, string $reason): Payout
    {
        return DB::transaction(function () use ($payout, $admin, $note, $reason): Payout {
            [, $payout] = $this->lock($payout);
            if (! in_array($payout->status, [PayoutStatus::Requested, PayoutStatus::Failed], true)) {
                throw $this->refused('Only a withdrawal waiting for approval (or one that failed) can be put on hold.');
            }
            $before = ['status' => $payout->status->value];
            $payout->forceFill(['status' => PayoutStatus::OnHold, 'owner_note' => $note, 'reviewed_at' => CarbonImmutable::now(), 'reviewed_by' => $admin->getKey()])->save();
            $this->audit->record('payout.held', $payout, $before, ['status' => PayoutStatus::OnHold->value, 'note' => $note], $reason, $admin);
            $this->tellOwner($payout, WithdrawalUpdated::HELD);

            return $payout;
        });
    }

    /**
     * The amount goes back to the owner's available balance (the reserving entry is reversed).
     *
     * @throws ValidationException on the "sensitive" bag (`action`)
     */
    public function reject(Payout $payout, User $admin, string $note, string $reason): Payout
    {
        return DB::transaction(function () use ($payout, $admin, $note, $reason): Payout {
            [, $payout] = $this->lock($payout);
            if (! in_array($payout->status, [PayoutStatus::Requested, PayoutStatus::OnHold, PayoutStatus::Failed], true)) {
                throw $this->refused('This withdrawal can no longer be rejected.');
            }
            $before = ['status' => $payout->status->value];
            $payout->forceFill(['status' => PayoutStatus::Rejected, 'owner_note' => $note, 'reviewed_at' => CarbonImmutable::now(), 'reviewed_by' => $admin->getKey()])->save();
            $this->ledger->reverseWithdrawal($payout);
            $this->audit->record('payout.rejected', $payout, $before, ['status' => PayoutStatus::Rejected->value, 'note' => $note, 'amount_cents' => $payout->amount_cents], $reason, $admin);
            $this->tellOwner($payout, WithdrawalUpdated::REJECTED);

            return $payout;
        });
    }

    /**
     * Pause (with a note the owner reads) or resume an owner's payouts. While paused the owner can't ask for a
     * withdrawal and the team can't send one; their earnings keep being added as usual.
     *
     * @throws ValidationException on the "sensitive" bag (`action`)
     */
    public function setPaused(User $owner, bool $paused, ?string $note, User $admin, string $reason): OwnerProfile
    {
        return DB::transaction(function () use ($owner, $paused, $note, $admin, $reason): OwnerProfile {
            $profile = OwnerProfile::query()->where('user_id', $owner->getKey())->lockForUpdate()->first()
                ?? tap((new OwnerProfile)->forceFill(['user_id' => $owner->getKey()]))->save();
            if ($profile->payouts_paused === $paused) {
                throw $this->refused($paused ? 'This owner\'s payouts are paused already.' : 'This owner\'s payouts are not paused.');
            }
            $profile->forceFill([
                'payouts_paused' => $paused,
                'payouts_paused_reason' => $paused ? $note : null,
                'payouts_paused_at' => $paused ? CarbonImmutable::now() : null,
            ])->save();
            $this->audit->record($paused ? 'payouts.paused' : 'payouts.resumed', $owner, ['payouts_paused' => ! $paused], array_filter(['payouts_paused' => $paused, 'note' => $note]), $reason, $admin);
            DB::afterCommit(fn () => $owner->notify(new OwnerPayoutsChanged($paused ? OwnerPayoutsChanged::PAUSED : OwnerPayoutsChanged::RESUMED, $note)));

            return $profile;
        });
    }

    /**
     * The team's correction to an owner's balance (+ or −, available at once). `$formKey` is the form's idempotency
     * key: the same form sent twice writes one entry.
     *
     * @throws ValidationException on the "sensitive" bag (`action`)
     */
    public function adjust(User $owner, int $cents, string $description, User $admin, string $reason, string $formKey): void
    {
        DB::transaction(function () use ($owner, $cents, $description, $admin, $reason, $formKey): void {
            $entry = $this->ledger->adjust($owner, $cents, $description, $admin, $formKey);
            if (! $entry->wasRecentlyCreated) {
                if ((int) $entry->account_id !== (int) $owner->getKey() || $entry->amount_cents !== $cents) {
                    throw $this->refused('This form was already sent. Please refresh the page and try again.');
                }

                return; // the same form sent twice
            }
            $this->audit->record('ledger.adjusted', $owner, [], ['entry' => $entry->ulid, 'amount_cents' => $cents, 'description' => $description], $reason, $admin);
            DB::afterCommit(fn () => $owner->notify(new OwnerPayoutsChanged(OwnerPayoutsChanged::ADJUSTED, $description, $cents)));
        });
    }

    /**
     * D31: the team sent a captain money by bank transfer and records it — at most what the captain is owed now
     * (available). The same form sent twice records one payment.
     *
     * @throws ValidationException on the "sensitive" bag (`amount` / `action`)
     */
    public function payCaptain(Captain $captain, int $amountCents, string $bankReference, User $admin, string $reason, string $formKey): Payout
    {
        $key = 'captain-payment-'.$formKey;
        $existing = Payout::query()->where('idempotency_key', $key)->first();
        if ($existing !== null) {
            if ($existing->payee_type !== LedgerAccount::Captain || (int) $existing->payee_id !== (int) $captain->user_id || $existing->amount_cents !== $amountCents) {
                throw $this->refused('This form was already sent. Please refresh the page and try again.');
            }

            return $existing; // the same form sent twice
        }

        return DB::transaction(function () use ($captain, $amountCents, $bankReference, $admin, $reason, $key): Payout {
            $locked = Captain::withTrashed()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            $user = $locked->user_id === null ? null : User::withTrashed()->find($locked->user_id);
            if ($user === null) {
                throw $this->refused('This captain has no login, so there is no balance to pay from.');
            }
            $available = $this->ledger->balances($user, LedgerAccount::Captain)['available'];
            if ($amountCents < 1 || $amountCents > $available) {
                throw ValidationException::withMessages(['amount' => $available > 0
                    ? 'Record between $0.01 and '.Money::format($available, 'always').' (what this captain is owed now).'
                    : 'Nothing is owed to this captain right now.'])->errorBag('sensitive');
            }

            $now = CarbonImmutable::now();
            $payout = (new Payout)->forceFill([
                'reference' => Payout::newReference(),
                'payee_type' => LedgerAccount::Captain,
                'payee_id' => $user->getKey(),
                'amount_cents' => $amountCents,
                'method' => PayoutMethod::Manual,
                'status' => PayoutStatus::Paid,
                'manual_reference' => $bankReference,
                'provider' => 'manual',
                'idempotency_key' => $key,
                'requested_at' => $now,
                'reviewed_at' => $now,
                'reviewed_by' => $admin->getKey(),
                'paid_at' => $now,
            ]);
            $payout->save();
            $this->ledger->recordCaptainPayment($payout, $user, $admin);
            $this->audit->record('captain.paid', $locked, [], ['payout' => $payout->reference, 'amount_cents' => $amountCents, 'manual_reference' => $bankReference], $reason, $admin);
            DB::afterCommit(fn () => $user->notify(new CaptainPayChanged(CaptainPayChanged::PAID, $amountCents, "Payment {$payout->reference} · bank transfer {$bankReference}")));

            return $payout;
        });
    }

    /**
     * 8.4: the team's correction to a captain's balance (+ or −, available at once), like an owner's.
     *
     * @throws ValidationException on the "sensitive" bag (`action`)
     */
    public function adjustCaptain(Captain $captain, int $cents, string $description, User $admin, string $reason, string $formKey): void
    {
        DB::transaction(function () use ($captain, $cents, $description, $admin, $reason, $formKey): void {
            $locked = Captain::withTrashed()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            $user = $locked->user_id === null ? null : User::withTrashed()->find($locked->user_id);
            if ($user === null) {
                throw $this->refused('This captain has no login, so there is no balance to adjust.');
            }
            $entry = $this->ledger->adjust($user, $cents, $description, $admin, 'captain-'.$formKey, LedgerAccount::Captain);
            if (! $entry->wasRecentlyCreated) {
                if ((int) $entry->account_id !== (int) $user->getKey() || $entry->amount_cents !== $cents) {
                    throw $this->refused('This form was already sent. Please refresh the page and try again.');
                }

                return; // the same form sent twice
            }
            $this->audit->record('captain.ledger_adjusted', $locked, [], ['entry' => $entry->ulid, 'amount_cents' => $cents, 'description' => $description], $reason, $admin);
            DB::afterCommit(fn () => $user->notify(new CaptainPayChanged(CaptainPayChanged::ADJUSTED, $cents, $description)));
        });
    }

    public function minimumCents(): int
    {
        return max(1, (int) $this->settings->get('min_withdrawal_cents', 5000));
    }

    /** Stripe's idempotency key for the withdrawal's current attempt. */
    public function transferKey(Payout $payout): string
    {
        return 'payout-'.$payout->ulid.'-'.$payout->attempts;
    }

    /**
     * The payee's profile and the withdrawal, both locked — in the same order as a new request (profile first).
     *
     * @return array{0: ?OwnerProfile, 1: Payout}
     */
    private function lock(Payout $payout): array
    {
        $profile = OwnerProfile::query()->where('user_id', $payout->payee_id)->lockForUpdate()->first();

        return [$profile, Payout::query()->whereKey($payout->getKey())->lockForUpdate()->firstOrFail()];
    }

    /** Before money is sent: payouts not paused, a balance that still covers it, and (Stripe) an active account. */
    private function ensureCanPay(Payout $payout, ?OwnerProfile $profile, PayoutMethod $method): void
    {
        if ($profile?->payouts_paused) {
            throw $this->refused('This owner\'s payouts are paused. Resume them first, or reject this withdrawal.');
        }
        $payee = $payout->payee;
        $available = $payee === null ? -1 : $this->ledger->balances($payee)['available'];
        if ($available < 0) {
            throw $this->refused('The owner\'s balance is below zero now ('.Money::format($available, 'always').'): a deduction came after the request. Hold or reject this withdrawal.');
        }
        if ($method === PayoutMethod::StripeConnect && ! $profile?->canReceivePayouts()) {
            throw $this->refused('The owner\'s Stripe payout account isn\'t active. Pay it by bank transfer, hold it or reject it.');
        }
    }

    private function markFailed(Payout $payout, string $why): Payout
    {
        return DB::transaction(function () use ($payout, $why): Payout {
            $payout = Payout::query()->whereKey($payout->getKey())->lockForUpdate()->firstOrFail();
            if ($payout->status !== PayoutStatus::Processing) {
                return $payout;
            }
            $payout->forceFill(['status' => PayoutStatus::Failed, 'failure_reason' => mb_substr($why, 0, 255)])->save();
            $this->audit->record('payout.failed', $payout, ['status' => PayoutStatus::Processing->value], ['status' => PayoutStatus::Failed->value, 'attempt' => $payout->attempts]);

            return $payout;
        });
    }

    /** Stripe clearly said no (a 4xx answer): nothing was transferred, so the next attempt may use a new key. */
    private function providerRefused(Throwable $exception): bool
    {
        if ($exception instanceof ApiConnectionException || $exception instanceof RateLimitException || ! $exception instanceof ApiErrorException) {
            return false;
        }
        $status = $exception->getHttpStatus();

        return $status !== null && $status >= 400 && $status < 500 && $status !== 409;
    }

    private function refused(string $message): ValidationException
    {
        return ValidationException::withMessages(['action' => $message])->errorBag('sensitive');
    }

    private function tellOwner(Payout $payout, string $kind): void
    {
        DB::afterCommit(fn () => $payout->payee?->notify(new WithdrawalUpdated($payout, $kind)));
    }
}
