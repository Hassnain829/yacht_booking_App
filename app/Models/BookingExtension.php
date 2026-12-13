<?php

namespace App\Models;

use App\Enums\ExtensionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A trip extension (PLAN §7.9, 8.5). Written only by TripExtensionService / ConfirmPaidExtension (nothing is
 * fillable); prices come from QuoteService::extension().
 *
 * @property ExtensionStatus $status
 * @property CarbonImmutable $old_ends_at
 * @property CarbonImmutable $new_ends_at
 * @property ?CarbonImmutable $hold_expires_at
 */
#[Fillable([])]
#[Hidden(['id', 'booking_id', 'payment_id', 'requested_by', 'idempotency_key'])]
class BookingExtension extends Model
{
    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Holds that still take the boat's (and the captain's) time.
     *
     * @param  Builder<self>  $query
     */
    public function scopeHolding(Builder $query, ?CarbonImmutable $now = null): void
    {
        $query->where('status', ExtensionStatus::Hold)->where('hold_expires_at', '>', $now ?? CarbonImmutable::now());
    }

    public function isHolding(?CarbonImmutable $now = null): bool
    {
        return $this->status === ExtensionStatus::Hold && $this->hold_expires_at !== null && $this->hold_expires_at->greaterThan($now ?? CarbonImmutable::now());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ExtensionStatus::class,
            'hours' => 'integer',
            'old_ends_at' => 'immutable_datetime',
            'new_ends_at' => 'immutable_datetime',
            'hold_expires_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'gratuity_cents' => 'integer',
            'total_cents' => 'integer',
            'lines' => 'array',
        ];
    }
}
