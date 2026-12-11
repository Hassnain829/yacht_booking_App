<?php

namespace App\Models;

use Database\Factories\BoatInsuranceFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A boat's insurance (PLAN §6.2, D24): the type the owner chose in the wizard, the Buoy-style owner and boat answers
 * (kept for the insurer — Buoy is added later), the commercial policy and the certificate of insurance (a private
 * file the admin checks). Set by the listing wizard's services (forceFill), never mass-assigned.
 */
#[Hidden(['id', 'boat_id', 'policy_number', 'coi_media_id'])]
class BoatInsurance extends Model
{
    /** @use HasFactory<BoatInsuranceFactory> */
    use HasFactory, HasUlids;

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /** @return BelongsTo<Boat, $this> */
    public function boat(): BelongsTo
    {
        return $this->belongsTo(Boat::class)->withTrashed();
    }

    /** @return BelongsTo<Media, $this> */
    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'coi_media_id');
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'owner_answers' => 'array',
            'boat_answers' => 'array',
            'boat_value_cents' => 'integer',
            'policy_number' => 'encrypted',
            'expires_on' => 'immutable_date',
            'certified_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
        ];
    }
}
