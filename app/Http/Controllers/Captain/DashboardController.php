<?php

namespace App\Http\Controllers\Captain;

use App\Enums\CaptainApplicationStatus;
use App\Http\Controllers\Controller;
use App\Support\Captain\CaptainTrips;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The captain dashboard (`/captain`, PLAN §7.8, 8.1). Until the team approves the profile it shows only the
 * application; then open offers, the next trips and license alerts.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, CaptainTrips $trips): View
    {
        $user = $request->user();
        $captain = $user->captain;
        abort_if($captain === null, 404);

        if ($captain->trashed() || $captain->application_status !== CaptainApplicationStatus::Approved) {
            return view('captain.application', ['captain' => $captain, 'unread' => $user->unreadNotifications()->count()]);
        }

        return view('captain.dashboard', [
            'captain' => $captain->load('documents'),
            'summary' => $trips->summary($captain),
            'offers' => $trips->openOffers($captain)->take(3),
            'upcoming' => $trips->upcoming($captain)->take(5),
            'notifications' => $user->notifications()->latest()->limit(5)->get(),
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }
}
