<?php

namespace App\Enums;

/** A payout of the platform's own share to the business bank (platform_payouts.status, D27) — Stripe's word. */
enum PlatformPayoutStatus: string
{
    case Pending = 'pending';
    case InTransit = 'in_transit';
    case Paid = 'paid';
    case Failed = 'failed';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InTransit => 'On its way',
            self::Paid => 'Arrived',
            self::Failed => 'Failed',
            self::Canceled => 'Cancelled',
        };
    }

    /** The admin pill's tone (x-admin.pill). */
    public function tone(): string
    {
        return match ($this) {
            self::Pending, self::InTransit => 'brass',
            self::Paid => 'success',
            self::Failed => 'danger',
            self::Canceled => 'muted',
        };
    }

    /** Money that left (or is leaving) the Stripe balance. */
    public function leftTheBalance(): bool
    {
        return ! in_array($this, [self::Failed, self::Canceled], true);
    }

    /** Stripe won't change it any more (a late, older webhook can't move it back). */
    public function isFinal(): bool
    {
        return in_array($this, [self::Paid, self::Failed, self::Canceled], true);
    }

    /** Stripe's payout status → ours. */
    public static function fromStripe(?string $status): self
    {
        return match ($status) {
            'in_transit' => self::InTransit,
            'paid' => self::Paid,
            'failed' => self::Failed,
            'canceled' => self::Canceled,
            default => self::Pending,
        };
    }
}
