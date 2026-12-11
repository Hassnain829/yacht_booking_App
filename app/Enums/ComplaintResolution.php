<?php

namespace App\Enums;

/**
 * How the admin resolved a report (booking_complaints.resolution, PLAN §7.6). A deduction is taken from the owner's
 * earnings (a − ledger entry); a refund goes back to the guest's card (RefundService). A rejected report has none.
 */
enum ComplaintResolution: string
{
    case NoAction = 'no_action';
    case Deduction = 'deduction';
    case Refund = 'refund';
    case DeductionAndRefund = 'deduction_and_refund';

    public function label(): string
    {
        return match ($this) {
            self::NoAction => 'No action',
            self::Deduction => 'Deduction from the owner',
            self::Refund => 'Refund to the guest',
            self::DeductionAndRefund => 'Deduction and refund',
        };
    }

    public function deducts(): bool
    {
        return $this === self::Deduction || $this === self::DeductionAndRefund;
    }

    public function refunds(): bool
    {
        return $this === self::Refund || $this === self::DeductionAndRefund;
    }
}
