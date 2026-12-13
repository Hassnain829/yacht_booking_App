<?php

namespace App\Policies;

use App\Models\BookingComplaint;
use App\Models\Captain;
use App\Models\Media;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may open a private file (insurance, licenses, complaint photos — PLAN §9). Public photos have their
 * own URL and are not served here. Anyone else gets a 404, so a file's existence is never revealed.
 * Readers added by later phases: the owner of the boat a guest's report is about sees its photos (7.4); a captain
 * sees their own license documents, the team's uploads included (8.1).
 */
class MediaPolicy
{
    public function view(User $user, Media $media): Response
    {
        $allowed = ! $media->isPublic()
            && ($user->can('access-admin') || ($user->isActive() && ($media->uploaded_by === $user->getKey() || $this->ownsReportedBoat($user, $media) || $this->ownLicense($user, $media))));

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    /** A license document on this captain's own profile. */
    private function ownLicense(User $user, Media $media): bool
    {
        if ($media->model_type !== (new Captain)->getMorphClass() || $media->collection !== 'license' || ! $user->can('access-captain-area')) {
            return false;
        }

        return Captain::query()->whereKey($media->model_id)->where('user_id', $user->getKey())->exists();
    }

    /** A photo of a report about a trip on this owner's boat. */
    private function ownsReportedBoat(User $user, Media $media): bool
    {
        if ($media->model_type !== (new BookingComplaint)->getMorphClass() || $media->collection !== BookingComplaint::PHOTOS || ! $user->can('access-owner-area')) {
            return false;
        }

        return BookingComplaint::query()->whereKey($media->model_id)->where('owner_id', $user->getKey())->exists();
    }
}
