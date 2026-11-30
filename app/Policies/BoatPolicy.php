<?php

namespace App\Policies;

use App\Enums\BoatOwnership;
use App\Enums\BoatStatus;
use App\Models\Boat;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Boats — house and owner (PLAN 3.4.3). The admin manages every boat (`manage-fleet`, the inherited abilities).
 * Owners (6.1+) have their own abilities on their own boats: anyone else's boat — or a house boat — is a 404,
 * never a 403, so a listing's existence isn't given away (PLAN §8.2 rule 3).
 */
class BoatPolicy extends ManagedRecordPolicy
{
    /** The statuses an owner can still change in the wizard (before it is submitted, or when changes were asked). */
    public const EDITABLE = [BoatStatus::Draft, BoatStatus::ChangesRequested];

    protected function ability(): string
    {
        return 'manage-fleet';
    }

    /** The owner's own listing, whatever its status. */
    public function ownListing(User $user, Boat $boat): Response
    {
        return $boat->ownership === BoatOwnership::Owner && $boat->owner_id === $user->getKey() && ! $boat->trashed()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** The admin's listing review (6.4): owner boats only — a house boat has no review (404). */
    public function reviewListing(User $user, Boat $boat): Response
    {
        return $user->can($this->ability()) && $boat->ownership === BoatOwnership::Owner && ! $boat->trashed()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** Change it in the wizard: the owner's own listing, still a draft or sent back for changes. */
    public function editListing(User $user, Boat $boat): Response
    {
        $own = $this->ownListing($user, $boat);

        return $own->allowed() && in_array($boat->status, self::EDITABLE, true) ? Response::allow() : Response::denyAsNotFound();
    }
}
