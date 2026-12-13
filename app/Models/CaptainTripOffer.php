<?php

namespace App\Models;

use App\Enums\CaptainOfferStatus;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A trip offered to a captain (PLAN §6.4, §7.8, 8.2): the first to accept gets the trip. Written only by
 * CaptainOfferService (nothing is fillable); `pay_cents` is the pay shown on the offer (R13).
 */
#[Hidden(['id', 'booking_id', 'captain_id', 'offered_by'])]
class CaptainTripOffer extends Model
{
    use HasUlids;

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

    /** @return BelongsTo<Captain, $this> */
    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function offeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'offered_by')->withTrashed();
    }

    /** Offers still waiting for an answer, before their deadline. @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', CaptainOfferStatus::Offered)->where('expires_at', '>', now());
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen() && $this->expires_at->isFuture();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => CaptainOfferStatus::class,
            'pay_cents' => 'integer',
            'expires_at' => 'immutable_datetime',
            'responded_at' => 'immutable_datetime',
        ];
    }
}
