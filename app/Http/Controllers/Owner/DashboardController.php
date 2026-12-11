<?php

namespace App\Http\Controllers\Owner;

use App\Enums\BoatStatus;
use App\Http\Controllers\Controller;
use App\Models\Boat;
use App\Support\Owner\OwnerTrips;
use Illuminate\Http\Request;
use Illuminate\Support\Fluent;
use Illuminate\View\View;

/**
 * Owner dashboard (mockup owner-dashboard.html; real since 6.6): the owner's boats and what needs doing, their
 * upcoming and completed trips and what they earned (OwnerTrips — an estimate until the Phase 7 ledger). Payouts,
 * reviews and complaints come with Phase 7.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, OwnerTrips $trips): View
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
            'openComplaints' => collect(), // complaints come with Phase 7
            'upcomingCount' => $all->where('is_upcoming', true)->count(),
            'completedCount' => $completed->count(),
            'balances' => ['earned' => (int) $completed->sum('net_cents')],
        ]);
    }
}
