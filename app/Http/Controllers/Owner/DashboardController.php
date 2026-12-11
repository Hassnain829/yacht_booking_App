<?php

namespace App\Http\Controllers\Owner;

use App\Enums\BoatStatus;
use App\Enums\ComplaintStatus;
use App\Http\Controllers\Controller;
use App\Models\Boat;
use App\Models\BookingComplaint;
use App\Models\User;
use App\Services\LedgerService;
use App\Support\Owner\OwnerTrips;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;
use Illuminate\View\View;

/**
 * Owner dashboard (mockup owner-dashboard.html; real since 6.6): the owner's boats and what needs doing, their
 * upcoming and completed trips, what they earned from trips that ran (the ledger, 7.3: after commission, refunds and
 * deductions) and the guests' reports waiting for their response (7.4). Reviews come later.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, OwnerTrips $trips, LedgerService $ledger): View
    {
        $owner = $request->user();
        $owner->loadMissing('ownerProfile');
        $boats = Boat::query()->where('owner_id', $owner->getKey())->latest('updated_at')->get()
            ->map(fn (Boat $boat) => new Fluent(['ulid' => $boat->ulid, 'status' => $boat->status, 'display_title' => $boat->title ?: 'Untitled boat']));
        $all = $trips->for($owner);
        $completed = $all->where('status', 'completed');

        return view('owner.dashboard', [
            'profile' => new Fluent([
                'name' => trim($owner->first_name.' '.$owner->last_name),
                'initials' => mb_strtoupper(mb_substr((string) $owner->first_name, 0, 1).mb_substr((string) $owner->last_name, 0, 1)),
                'rating_avg' => null,
                'reviews_count' => 0,
                'response_rate' => null,
                'payout_account' => (bool) $owner->ownerProfile?->canReceivePayouts(),
            ]),
            'boats' => $boats,
            'drafts' => $boats->filter(fn (Fluent $boat) => $boat->status === BoatStatus::Draft)->values(),
            'pending' => $boats->filter(fn (Fluent $boat) => $boat->status === BoatStatus::PendingReview)->values(),
            'openComplaints' => $this->openComplaints($owner),
            'upcomingCount' => $all->where('is_upcoming', true)->count(),
            'completedCount' => $completed->count(),
            'balances' => ['earned' => $ledger->earnedToDate($owner)],
        ]);
    }

    /** @return Collection<int, Fluent> the open reports about the owner's trips, in the dashboard's shape */
    private function openComplaints(User $owner): Collection
    {
        $tz = config('app.display_timezone');

        return BookingComplaint::query()->where('owner_id', $owner->getKey())->where('status', ComplaintStatus::Open)
            ->with('booking')->orderBy('opened_at')->get()
            ->map(fn (BookingComplaint $complaint) => new Fluent([
                'ulid' => $complaint->ulid,
                'category_label' => $complaint->category->label(),
                'owner_response' => $complaint->owner_response,
                'booking' => new Fluent(['ref' => $complaint->booking->reference, 'starts_at' => $complaint->booking->starts_at->setTimezone($tz)]),
            ]));
    }
}
