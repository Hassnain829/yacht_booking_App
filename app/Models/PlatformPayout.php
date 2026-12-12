<?php

namespace App\Models;

use App\Enums\PlatformPayoutStatus;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Pay out my share" (D27): the platform's own money sent from its Stripe balance to the business bank. Written only
 * by PlatformFinance (forceFill); its status is Stripe's word.
 */
#[Hidden(['id', 'requested_by', 'idempotency_key'])]
class PlatformPayout extends Model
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

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'status' => PlatformPayoutStatus::class,
            'arrival_date' => 'immutable_date',
        ];
    }
}
