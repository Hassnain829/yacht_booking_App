<?php

namespace App\Models;

use App\Enums\LedgerAccount;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One line of an owner's (or, in Phase 8, a captain's) money (PLAN §6.6, 7.2). Written only by LedgerService.
 *
 * Append-only: nothing is fillable, an entry's amount, account, type, booking and key can't change once written, and
 * an entry can't be deleted — a mistake is corrected with a new entry (a reversal or an adjustment), so every balance
 * can always be traced back line by line.
 */
#[Hidden(['id', 'account_id', 'booking_id', 'refund_id', 'payout_id', 'complaint_id', 'created_by', 'idempotency_key', 'meta'])]
class LedgerEntry extends Model
{
    use HasUlids;

    /** Fixed once written. */
    private const LOCKED = ['account_type', 'account_id', 'booking_id', 'refund_id', 'complaint_id', 'payout_id', 'type', 'amount_cents', 'idempotency_key', 'created_by'];

    protected static function booted(): void
    {
        static::updating(function (LedgerEntry $entry): void {
            if ($entry->isDirty(self::LOCKED)) {
                throw new LogicException('A ledger entry is append-only: write a new entry instead of changing this one.');
            }
        });
        static::deleting(fn () => throw new LogicException('A ledger entry is never deleted.'));
    }

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return BelongsTo<User, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_id')->withTrashed();
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<BookingComplaint, $this> the report a deduction came from (7.4) */
    public function complaint(): BelongsTo
    {
        return $this->belongsTo(BookingComplaint::class, 'complaint_id');
    }

    /** @return BelongsTo<Payout, $this> the withdrawal a `payout` entry reserves (7.5) */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class);
    }

    /** @return BelongsTo<Refund, $this> */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    /**
     * An owner's (or captain's) entries.
     *
     * @param  Builder<LedgerEntry>  $query
     */
    public function scopeOf(Builder $query, User $user, LedgerAccount $account = LedgerAccount::Owner): void
    {
        $query->where('account_type', $account)->where('account_id', $user->getKey());
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'account_type' => LedgerAccount::class,
            'type' => LedgerEntryType::class,
            'status' => LedgerEntryStatus::class,
            'amount_cents' => 'integer',
            'available_at' => 'immutable_datetime',
            'meta' => 'array',
        ];
    }
}
