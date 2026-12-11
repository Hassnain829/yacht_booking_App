<?php

namespace App\Enums;

/**
 * Where a ledger entry's money stands (ledger_entries.status, PLAN §7.6):
 *  - pending: earned, released 72 h after the trip ends (7.3) when nobody reported a problem;
 *  - available: counts toward what the owner can withdraw (− entries reduce it; a withdrawal is − while it is sent);
 *  - on_hold: a complaint (7.4) or the team holds it;
 *  - paid: a withdrawal the bank received (7.5);
 *  - reversed: cancelled (e.g. a rejected withdrawal) — counted nowhere.
 */
enum LedgerEntryStatus: string
{
    case Pending = 'pending';
    case Available = 'available';
    case OnHold = 'on_hold';
    case Paid = 'paid';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Available => 'Available',
            self::OnHold => 'On hold',
            self::Paid => 'Paid out',
            self::Reversed => 'Reversed',
        };
    }

    /** The statement badge's classes (the owner earnings design). */
    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'bg-navy-100 text-navy-700',
            self::Available => 'bg-emerald-100 text-emerald-800',
            self::OnHold => 'bg-amber-100 text-amber-800',
            self::Paid => 'bg-brass-100 text-brass-800',
            self::Reversed => 'bg-navy-50 text-navy-400',
        };
    }

    /** @return list<self> the statuses that count toward the available balance */
    public static function settled(): array
    {
        return [self::Available, self::Paid];
    }
}
