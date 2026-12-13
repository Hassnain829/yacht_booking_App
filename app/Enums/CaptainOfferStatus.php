<?php

namespace App\Enums;

/**
 * A trip offer to a captain (PLAN §7.8, 8.2). Only `offered` is open; the first captain to accept gets the trip and
 * the other open offers become `filled`. The team can withdraw open offers; past the deadline they `expired`.
 */
enum CaptainOfferStatus: string
{
    case Offered = 'offered';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Filled = 'filled';
    case Withdrawn = 'withdrawn';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Offered => 'Waiting for an answer',
            self::Accepted => 'Accepted',
            self::Declined => 'Declined',
            self::Filled => 'Taken by another captain',
            self::Withdrawn => 'Withdrawn',
            self::Expired => 'Expired',
        };
    }

    /** The admin pill's tone (x-admin.pill). */
    public function tone(): string
    {
        return match ($this) {
            self::Offered => 'warning',
            self::Accepted => 'success',
            self::Declined, self::Withdrawn, self::Filled => 'muted',
            self::Expired => 'danger',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Offered;
    }
}
