<?php

namespace App\Enums;

/**
 * Where a guest's problem report is (booking_complaints.status, PLAN §7.6, 7.4):
 *  - open: the trip's owner earnings are on hold; the owner can respond once, the admin decides;
 *  - resolved: the admin decided (no action, a deduction from the owner and / or a refund to the guest);
 *  - rejected: the admin found nothing to act on.
 * The owner's "Under review" is an open report they already responded to (not a status of its own).
 */
enum ComplaintStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Resolved => 'Resolved',
            self::Rejected => 'Closed — no action',
        };
    }

    /** The admin status pill's tone (x-admin.pill). */
    public function tone(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Resolved => 'success',
            self::Rejected => 'muted',
        };
    }
}
