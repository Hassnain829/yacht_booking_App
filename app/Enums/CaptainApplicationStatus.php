<?php

namespace App\Enums;

/**
 * Where a captain's account stands (PLAN §7.8, 8.1). An application waits for the team; an invited captain is
 * approved when they accept the invite; profiles the team made before Phase 8 are approved.
 */
enum CaptainApplicationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for review',
            self::Approved => 'Approved',
            self::Rejected => 'Not approved',
        };
    }

    /** The admin pill's tone (x-admin.pill). */
    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }
}
