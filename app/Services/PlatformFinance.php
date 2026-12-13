<?php

namespace App\Services;

use App\Enums\BookingItemType;
use App\Enums\LedgerAccount;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\PaymentIntentStatus;
use App\Enums\PlatformPayoutStatus;
use App\Enums\RefundStatus;
use App\Models\BookingItem;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PlatformPayout;
use App\Models\Refund;
use App\Models\User;
use App\Services\Payments\PayoutGateway;
use App\Support\Money;
use App\Support\Payments\PlatformBalance;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\RateLimitException;
use Throwable;

/**
 * The platform's own money (D27, Admin → Finance). Card payments land in the platform's Stripe balance, owners' shares
 * included, and the Stripe payout schedule stays manual — so the team sees, side by side:
 *
 *  - the Stripe balance (Stripe's own answer: available now, and pending card money);
 *  - what is owed to owners (the ledger: every owner amount not paid out yet, withdrawals being sent included);
 *  - what is the platform's to pay out now = the available balance, but never so much that what is left in Stripe
 *    (available + pending) can't cover what owners are owed.
 *
 * "Pay out my share" sends that amount (or less) to the business bank set in the Stripe Dashboard — one at a time
 * (a lock, and the balance asked again inside it), audit-logged; its status is Stripe's word (`payout.*` webhooks).
 */
final class PlatformFinance
{
    private const LOCK = 'platform-payout';

    public function __construct(
        private PayoutGateway $gateway,
        private LedgerService $ledger,
        private AuditService $audit,
    ) {}

    /**
     * @return array{balance: ?PlatformBalance, owed: array{pending: int, on_hold: int, available: int, in_progress: int, total: int, owed_to_us: int, accounts: int}, payable: int, error: ?string}
     */
    public function position(): array
    {
        $owed = $this->ledger->owedToAccounts();
        try {
            $balance = $this->gateway->balance();
        } catch (Throwable $exception) {
            Log::warning('Stripe balance could not be read', ['error' => $exception->getMessage()]);

            return ['balance' => null, 'owed' => $owed, 'payable' => 0, 'error' => 'We could not reach Stripe to read the balance. Please try again in a minute.'];
        }

        return ['balance' => $balance, 'owed' => $owed, 'payable' => self::payable($balance, $owed['total']), 'error' => null];
    }

    /** The platform's to pay out now: available, while what stays in Stripe still covers what owners are owed. */
    public static function payable(PlatformBalance $balance, int $owedCents): int
    {
        return max(0, min($balance->availableCents, $balance->totalCents() - $owedCents));
    }

    /**
     * "Pay out my share" to the business bank (the one in the Stripe Dashboard).
     *
     * @throws ValidationException on the "sensitive" bag (`amount`, `action`)
     */
    public function payOut(User $admin, int $amountCents, string $reason): PlatformPayout
    {
        try {
            return Cache::lock(self::LOCK, 60)->block(10, fn () => $this->payOutLocked($admin, $amountCents, $reason));
        } catch (LockTimeoutException) {
            throw $this->refused('action', 'Another payout is being sent right now. Please try again in a minute.');
        }
    }

    /**
     * Stripe's word on one of our payouts (signed `payout.*` webhook on the platform's endpoint).
     *
     * @param  array<string, mixed>  $object
     */
    public function syncFromProvider(array $object): void
    {
        $id = is_string($object['id'] ?? null) ? $object['id'] : null;
        $ours = is_string($object['metadata']['platform_payout'] ?? null) ? $object['metadata']['platform_payout'] : null;
        $payout = ($id ? PlatformPayout::query()->where('provider_payout_id', $id)->first() : null)
            ?? ($ours ? PlatformPayout::query()->where('ulid', $ours)->first() : null);
        if ($payout === null) {
            return; // made in the Stripe Dashboard: not ours
        }
        $status = PlatformPayoutStatus::fromStripe(is_string($object['status'] ?? null) ? $object['status'] : null);
        if ($payout->status->isFinal() && ! $status->isFinal()) {
            return; // an older event arriving late
        }
        $arrival = is_int($object['arrival_date'] ?? null) ? CarbonImmutable::createFromTimestamp($object['arrival_date']) : null;
        $payout->forceFill([
            'provider_payout_id' => $payout->provider_payout_id ?? $id,
            'status' => $status,
            'arrival_date' => $arrival ?? $payout->arrival_date,
            'failure_reason' => is_string($object['failure_message'] ?? null) ? mb_substr($object['failure_message'], 0, 255) : $payout->failure_reason,
        ])->save();
    }

    /**
     * This month's money (Chicago), for information: collected, refunded, card fees, the owners' share (their net
     * ledger entries written this month), the platform's share, and of it our commission and the tax to remit.
     *
     * @return array{label: string, collected: int, refunded: int, fees: int, owners: int, captains: int, platform: int, commission: int, tax: int, paid_out: int}
     */
    public function month(?CarbonImmutable $now = null): array
    {
        $tz = config('app.display_timezone');
        $start = ($now ?? CarbonImmutable::now())->setTimezone($tz)->startOfMonth();
        $range = [$start->utc(), $start->addMonth()->utc()];
        $paid = Payment::query()->where('status', PaymentIntentStatus::Succeeded)->whereBetween('paid_at', $range)->get(['amount_cents', 'fee_cents']);
        $collected = (int) $paid->sum('amount_cents');
        $fees = (int) $paid->sum(fn (Payment $payment) => $payment->fee_cents ?? CancellationPolicyService::estimateFee($payment->amount_cents));
        $refunded = (int) Refund::query()->where('status', RefundStatus::Succeeded)->whereBetween('refunded_at', $range)->sum('amount_cents');
        $entries = LedgerEntry::query()->where('status', '!=', LedgerEntryStatus::Reversed)->where('type', '!=', LedgerEntryType::Payout)->whereBetween('created_at', $range);
        $owners = (int) (clone $entries)->where('account_type', LedgerAccount::Owner)->sum('amount_cents');
        $captains = (int) (clone $entries)->where('account_type', LedgerAccount::Captain)->sum('amount_cents'); // 8.4
        $commission = -(int) (clone $entries)->where('type', LedgerEntryType::Commission)->sum('amount_cents');
        $tax = (int) BookingItem::query()->where('type', BookingItemType::Tax)
            ->whereHas('booking.payments', fn ($query) => $query->where('status', PaymentIntentStatus::Succeeded)->whereBetween('paid_at', $range))->sum('amount_cents');
        $paidOut = (int) PlatformPayout::query()->whereNotIn('status', [PlatformPayoutStatus::Failed, PlatformPayoutStatus::Canceled])->whereBetween('created_at', $range)->sum('amount_cents');

        return [
            'label' => $start->format('F Y'),
            'collected' => $collected,
            'refunded' => $refunded,
            'fees' => $fees,
            'owners' => $owners,
            'captains' => $captains,
            'platform' => $collected - $refunded - $fees - $owners - $captains,
            'commission' => $commission,
            'tax' => $tax,
            'paid_out' => $paidOut,
        ];
    }

    private function payOutLocked(User $admin, int $amountCents, string $reason): PlatformPayout
    {
        $position = $this->position(); // asked again inside the lock: an earlier payout is already off the balance
        if ($position['balance'] === null) {
            throw $this->refused('action', (string) $position['error']);
        }
        if ($amountCents < 1 || $amountCents > $position['payable']) {
            throw $this->refused('amount', $position['payable'] > 0
                ? 'Pay out between $1.00 and '.Money::format($position['payable'], 'always').' (what is yours beyond what owners are owed).'
                : 'Nothing can be paid out right now: the Stripe balance only covers what owners are owed (or is still pending).');
        }

        $payout = DB::transaction(function () use ($admin, $amountCents, $reason, $position): PlatformPayout {
            $payout = tap((new PlatformPayout)->forceFill([
                'amount_cents' => $amountCents,
                'provider' => $this->gateway->name(),
                'status' => PlatformPayoutStatus::Pending,
                'idempotency_key' => 'platform-payout-'.Str::lower((string) Str::ulid()),
                'requested_by' => $admin->getKey(),
            ]))->save();
            $this->audit->record('finance.platform_payout', $payout, [], [
                'amount_cents' => $amountCents,
                'stripe_available_cents' => $position['balance']->availableCents,
                'stripe_pending_cents' => $position['balance']->pendingCents,
                'owed_to_owners_cents' => $position['owed']['total'],
            ], $reason, $admin);

            return $payout;
        });

        try {
            $result = $this->gateway->payoutToBank($amountCents, $payout->idempotency_key, ['platform_payout' => $payout->ulid]);
        } catch (Throwable $exception) {
            if (! $this->providerRefused($exception)) {
                Log::warning('Platform payout: no answer from Stripe', ['payout' => $payout->ulid, 'error' => $exception->getMessage()]);

                return $payout; // pending: Stripe's webhook tells us what happened
            }
            $payout->forceFill(['status' => PlatformPayoutStatus::Failed, 'failure_reason' => mb_substr($exception->getMessage(), 0, 255)])->save();
            Log::warning('Platform payout refused', ['payout' => $payout->ulid, 'error' => $exception->getMessage()]);

            throw $this->refused('action', 'Stripe refused the payout: '.$exception->getMessage().' (Check that the payout schedule is manual and the bank account is set: Stripe Dashboard → Settings → Payouts.)');
        }

        $payout->forceFill([
            'provider_payout_id' => $result->id,
            'status' => $result->status,
            'arrival_date' => $result->arrivalDate,
            'failure_reason' => $result->failureReason,
        ])->save();

        return $payout;
    }

    /** Stripe clearly said no (a 4xx answer): nothing left the balance. */
    private function providerRefused(Throwable $exception): bool
    {
        if ($exception instanceof ApiConnectionException || $exception instanceof RateLimitException || ! $exception instanceof ApiErrorException) {
            return false;
        }
        $status = $exception->getHttpStatus();

        return $status !== null && $status >= 400 && $status < 500 && $status !== 409;
    }

    private function refused(string $field, string $message): ValidationException
    {
        return ValidationException::withMessages([$field => $message])->errorBag('sensitive');
    }
}
