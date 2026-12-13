<?php

namespace App\Support;

use App\Models\User;

/**
 * Where a signed-in user lands (PLAN §4.2) when there is no page they were trying to reach:
 * the admin → the admin dashboard, an owner → the owner dashboard, a captain → the captain dashboard (8.1),
 * everyone else → My trips.
 */
final class Home
{
    public static function for(?User $user): string
    {
        return match (true) {
            $user?->isAdmin() === true => route('admin.dashboard'),
            $user?->isOwner() === true => route('owner.dashboard'),
            $user?->isCaptain() === true => route('captain.dashboard'),
            default => route('account.trips.index'),
        };
    }
}
