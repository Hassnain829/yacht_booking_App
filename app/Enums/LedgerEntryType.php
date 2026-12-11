<?php

namespace App\Enums;

/** What a ledger entry is (ledger_entries.type, PLAN §6.6 / §7.5–7.6). Earnings are +, what comes off them −. */
enum LedgerEntryType: string
{
    /** The owner's lines of a trip: charter, fuel & cleaning, their add-ons, their captain. */
    case Earning = 'earning';

    /** Our commission on the charter (−). */
    case Commission = 'commission';

    /** The guest's gratuity when the owner captains (100% theirs). */
    case Gratuity = 'gratuity';

    /** The owner's share of a cancelled trip's refund (−). */
    case RefundReversal = 'refund_reversal';

    /** Taken off after a complaint (−, 7.4). */
    case Deduction = 'deduction';

    /** The team's correction, + or − (7.5). */
    case Adjustment = 'adjustment';

    /** A withdrawal to the owner's bank (−, 7.5). */
    case Payout = 'payout';

    public function label(): string
    {
        return match ($this) {
            self::Earning => 'Trip earnings',
            self::Commission => 'Commission',
            self::Gratuity => 'Gratuity',
            self::RefundReversal => 'Refund',
            self::Deduction => 'Complaint deduction',
            self::Adjustment => 'Adjustment',
            self::Payout => 'Withdrawal',
        };
    }

    /** @return list<self> the entries that belong to a trip (summed into one statement row) */
    public static function tripTypes(): array
    {
        return [self::Earning, self::Commission, self::Gratuity, self::RefundReversal];
    }
}
