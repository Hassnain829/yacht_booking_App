<?php

namespace App\Enums;

/**
 * How a withdrawal is paid (payouts.method, D26): a Stripe Connect transfer to the owner's payout account, or — the
 * fallback — a bank transfer the admin makes outside the site and records with its reference.
 */
enum PayoutMethod: string
{
    case StripeConnect = 'stripe_connect';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::StripeConnect => 'Stripe transfer',
            self::Manual => 'Bank transfer (manual)',
        };
    }
}
