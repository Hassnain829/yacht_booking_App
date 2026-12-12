<?php

namespace App\Models;

use App\Enums\LedgerAccount;
use App\Enums\LedgerEntryType;
use App\Enums\PayoutMethod;
use App\Enums\PayoutStatus;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A withdrawal (PLAN §7.6, 7.5): an owner's request for their available earnings, and how the team paid it. Written
 * only by WithdrawalService (forceFill), never mass-assigned. URLs use the `ulid`; people quote the `reference`.
 * Its amount is reserved by a − `payout` ledger entry from the moment it is asked for.
 */
#[Hidden(['id', 'payee_id', 'reviewed_by', 'idempotency_key', 'provider_transfer_id', 'attempts', 'failure_reason'])]
class Payout extends Model
{
    use HasUlids;

    private const REFERENCE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** A new unused reference, e.g. PO-7K3P9Q. */
    public static function newReference(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
            }
            $reference = 'PO-'.$code;
        } while (self::query()->where('reference', $reference)->exists());

        return $reference;
    }

    /** @return BelongsTo<User, $this> the owner (a closed account's withdrawals stay readable) */
    public function payee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payee_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    /** @return HasOne<LedgerEntry, $this> the − entry that reserves the amount */
    public function ledgerEntry(): HasOne
    {
        return $this->hasOne(LedgerEntry::class)->where('type', LedgerEntryType::Payout);
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    /**
     * A payee's withdrawals.
     *
     * @param  Builder<Payout>  $query
     */
    public function scopeOf(Builder $query, User $user, LedgerAccount $account = LedgerAccount::Owner): void
    {
        $query->where('payee_type', $account)->where('payee_id', $user->getKey());
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'payee_type' => LedgerAccount::class,
            'amount_cents' => 'integer',
            'method' => PayoutMethod::class,
            'status' => PayoutStatus::class,
            'attempts' => 'integer',
            'requested_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
        ];
    }
}
