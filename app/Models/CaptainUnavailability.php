<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Time a captain can't drive (PLAN §6.4, 8.1): whole days off, stored as UTC [starts_at, ends_at). Entered by the
 * captain or the team through CaptainAccountService; AvailabilityService::captainBusyIntervals() reads it.
 */
#[Hidden(['id', 'captain_id', 'created_by'])]
class CaptainUnavailability extends Model
{
    use HasUlids;

    protected $table = 'captain_unavailability';

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return BelongsTo<Captain, $this> */
    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class)->withTrashed();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }
}
