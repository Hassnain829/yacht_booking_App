<?php

namespace App\Enums;

/** A trip extension's status (booking_extensions.status, PLAN §7.9, 8.5). */
enum ExtensionStatus: string
{
    /** Waiting for payment; the extra time is taken from everyone else until hold_expires_at. */
    case Hold = 'hold';
    /** Paid: the booking's end moved. */
    case Paid = 'paid';
    /** The hold ran out unpaid (or the time was taken before the late payment arrived). */
    case Expired = 'expired';
    /** The guest picked another option instead. */
    case Cancelled = 'cancelled';
    /** The admin refunded it (R16). */
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Hold => 'Waiting for payment',
            self::Paid => 'Paid',
            self::Expired => 'Expired',
            self::Cancelled => 'Cancelled',
            self::Refunded => 'Refunded',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Paid => 'success',
            self::Hold => 'warning',
            self::Refunded => 'brass',
            default => 'muted',
        };
    }
}
