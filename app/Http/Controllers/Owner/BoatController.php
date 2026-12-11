<?php

namespace App\Http\Controllers\Owner;

use App\Enums\BoatStatus;
use App\Http\Controllers\Controller;
use App\Models\Boat;
use App\Policies\BoatPolicy;
use App\Services\ListingWizard;
use Illuminate\Http\Request;
use Illuminate\Support\Fluent;
use Illuminate\View\View;

/**
 * "My boats" (mockup my-boats.html; real since 6.1): the owner's own listings, newest first. A draft continues in
 * the wizard and can be deleted; a listing sent back for changes opens the wizard again; a submitted one waits for the
 * team (6.4), a rejected one shows why. Managing a published boat
 * (calendar, prices, add-ons) comes with 6.5.
 */
class BoatController extends Controller
{
    /** The wizard step → what the card says is next. */
    private const NEXT_UP = [
        'intro' => 'Getting started', 'insuranceType' => 'Insurance type', 'location' => 'Location', 'title' => 'Title & description',
        'cancellation' => 'Cancellation policy', 'rules' => 'Rules', 'features' => 'Features', 'photos' => 'Photos', 'specs' => 'Specifications',
        'availability' => 'Availability', 'advance' => 'Advance notice', 'multi' => 'Bookings per day', 'operators' => 'Captain & trip lengths',
        'pricing' => 'Price', 'insurance' => 'Insurance', 'insuranceOwner' => 'Insurance questions', 'insuranceBoat' => 'Insurance questions',
        'policy' => 'Insurance policy', 'review' => 'Review and submit',
    ];

    private const STATUS_CLASSES = [
        'draft' => 'bg-navy-100 text-navy-700',
        'pending_review' => 'bg-amber-100 text-amber-800',
        'changes_requested' => 'bg-red-100 text-red-700',
        'approved' => 'bg-emerald-100 text-emerald-800',
        'published' => 'bg-emerald-100 text-emerald-800',
        'rejected' => 'bg-red-100 text-red-700',
        'paused' => 'bg-navy-100 text-navy-700',
    ];

    public function index(Request $request): View
    {
        $boats = Boat::query()
            ->where('owner_id', $request->user()->getKey())
            ->with(['photos'])
            ->withCount('photos')
            ->latest('updated_at')
            ->get()
            ->map(fn (Boat $boat) => $this->card($boat));

        return view('owner.boats', ['boats' => $boats]);
    }

    private function card(Boat $boat): Fluent
    {
        $status = $boat->status;
        $editable = in_array($status, BoatPolicy::EDITABLE, true);
        $live = ListingWizard::isLive($boat);

        return new Fluent([
            'ulid' => $boat->ulid,
            'status' => $status->value,
            'status_label' => $status === BoatStatus::Draft ? 'In progress' : $status->label(),
            'status_class' => self::STATUS_CLASSES[$status->value] ?? 'bg-navy-100 text-navy-700',
            'cover' => $boat->photos->first()?->url('card'),
            'photos_count' => $boat->photos_count,
            'updated_at' => $boat->updated_at,
            'display_title' => $boat->title,
            'meta' => collect([
                trim(implode(' ', array_filter([$boat->year, $boat->make, $boat->model]))),
                $boat->length_ft ? "{$boat->length_ft} ft" : null,
                $boat->marina_name ?? $boat->city,
            ])->filter()->implode(' · '),
            'next_up' => self::NEXT_UP[$boat->wizard_step] ?? 'Boat details',
            'review_notes' => in_array($status, [BoatStatus::ChangesRequested, BoatStatus::Rejected], true) ? $boat->review_notes : null,
            'booking_enabled' => $boat->booking_enabled,
            'edit_url' => $editable || $live ? route('listing.edit', $boat) : null,
            'manage_url' => $live ? route('owner.boats.availability', $boat) : null,
            'changes_pending' => ! empty($boat->pending_changes),
            'changes_submitted' => $boat->changes_submitted_at !== null,
            'delete_url' => $status === BoatStatus::Draft ? route('listing.destroy', $boat) : null,
        ]);
    }
}
