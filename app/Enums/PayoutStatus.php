<?php

namespace App\Enums;

/**
 * Where a withdrawal stands (payouts.status, PLAN §7.6, 7.5). The amount is reserved in the owner's ledger from the
 * moment it is asked for until it is paid (the entry becomes `paid`) or rejected (the entry is reversed).
 *
 *   requested ──approve──▶ processing ──Stripe transfer──▶ paid
 *       │  ▲                   │ Stripe refused it
 *       ▼  │ approve           ▼
 *    on_hold ◀──hold──────── failed ──retry──▶ processing
 *       │                      │
 *       └──────reject──────────┴──▶ rejected        (manual method: approve → paid at once)
 */
enum PayoutStatus: string
{
    case Requested = 'requested';
    case OnHold = 'on_hold';
    case Processing = 'processing';
    case Failed = 'failed';
    case Paid = 'paid';
    case Rejected = 'rejected';

    /** What the admin sees. */
    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Waiting for approval',
            self::OnHold => 'On hold',
            self::Processing => 'Sending',
            self::Failed => 'Transfer failed',
            self::Paid => 'Paid',
            self::Rejected => 'Rejected',
        };
    }

    /** What the owner sees (a failed transfer is the team's to fix, not the owner's). */
    public function ownerLabel(): string
    {
        return match ($this) {
            self::Requested => 'Requested',
            self::OnHold => 'On hold',
            self::Processing, self::Failed => 'Being sent',
            self::Paid => 'Paid',
            self::Rejected => 'Rejected',
        };
    }

    /** The admin pill's tone (x-admin.pill). */
    public function tone(): string
    {
        return match ($this) {
            self::Requested, self::OnHold => 'warning',
            self::Processing => 'brass',
            self::Failed => 'danger',
            self::Paid => 'success',
            self::Rejected => 'muted',
        };
    }

    /** The owner's history badge (the Phase 1 payouts design). */
    public function badge(): string
    {
        return match ($this) {
            self::Requested, self::OnHold => 'bg-amber-100 text-amber-800',
            self::Processing, self::Failed => 'bg-navy-100 text-navy-700',
            self::Paid => 'bg-emerald-100 text-emerald-800',
            self::Rejected => 'bg-red-100 text-red-700',
        };
    }

    /** Still with the team: its amount is reserved, and the owner can't ask for another one. */
    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Requested, self::OnHold, self::Processing, self::Failed];
    }
}
