<?php

namespace App\Policies;

use App\Models\BookingComplaint;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Guests' problem reports (PLAN §8.2 rule 3, 7.4). The boat's owner reads and answers the reports about their trips;
 * anyone else gets a 404, never a 403, so a report's existence isn't given away. The guest reaches theirs through
 * their trip (BookingPolicy); the admin screens use the `resolve-complaints` gate.
 */
class BookingComplaintPolicy
{
    public function respond(User $user, BookingComplaint $complaint): Response
    {
        return $complaint->owner_id !== null && $complaint->owner_id === $user->getKey() && $user->can('access-owner-area')
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
