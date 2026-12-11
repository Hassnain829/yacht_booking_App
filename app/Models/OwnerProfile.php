<?php

namespace App\Models;

use App\Enums\ConnectStatus;
use Database\Factories\OwnerProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An owner's business profile (PLAN §6.1). Created when a customer starts listing a boat (6.1). The payout fields
 * (Stripe Connect, pausing payouts, a commission override) are set by the platform in Phase 7 — never from a
 * request: only the owner's own business details are fillable. The Connect fields come only from Stripe's answer
 * about the account (PayoutAccountService, 7.1).
 */
#[Fillable(['business_type', 'company_name', 'street', 'city', 'state', 'zip', 'years_operating'])]
#[Hidden(['id', 'user_id', 'stripe_account_id', 'connect_disabled_reason', 'admin_notes'])]
class OwnerProfile extends Model
{
    /** @use HasFactory<OwnerProfileFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Stripe can be asked to send this owner money (7.5 also checks 2FA, paused payouts and the balance). */
    public function canReceivePayouts(): bool
    {
        return $this->stripe_account_id !== null && $this->connect_status === ConnectStatus::Active && $this->payouts_enabled;
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'years_operating' => 'integer',
            'connect_status' => ConnectStatus::class,
            'payouts_enabled' => 'boolean',
            'connect_requirements_due' => 'integer',
            'connect_checked_at' => 'immutable_datetime',
            'connected_at' => 'immutable_datetime',
            'payouts_paused' => 'boolean',
            'payouts_paused_at' => 'immutable_datetime',
            'commission_bp' => 'integer',
            'verified_at' => 'immutable_datetime',
            'admin_notes' => 'encrypted',
        ];
    }
}
