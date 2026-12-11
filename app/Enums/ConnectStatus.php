<?php

namespace App\Enums;

/**
 * An owner's payout account at Stripe Connect Express (owner_profiles.connect_status, PLAN 7.1). Set only from
 * Stripe's own answer about the account (the API, or a signed Connect webhook) — never from a request.
 */
enum ConnectStatus: string
{
    /** No payout account yet. */
    case None = 'none';

    /** Created; the owner hasn't finished Stripe's form, or Stripe is still checking it. */
    case Pending = 'pending';

    /** Stripe can send money to the owner's bank. */
    case Active = 'active';

    /** Stripe needs more information before it pays out. */
    case Restricted = 'restricted';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Not connected',
            self::Pending => 'Setup not finished',
            self::Active => 'Active',
            self::Restricted => 'Needs attention',
        };
    }

    /** The colour of its badge (x-admin.pill tones). */
    public function tone(): string
    {
        return match ($this) {
            self::None => 'muted',
            self::Pending => 'warning',
            self::Active => 'success',
            self::Restricted => 'danger',
        };
    }
}
