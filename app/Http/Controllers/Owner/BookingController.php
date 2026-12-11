<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Support\Owner\OwnerTrips;
use Illuminate\Http\Request;
use Illuminate\Support\Fluent;
use Illuminate\View\View;

/**
 * Bookings on the owner's boats (real since 6.6, OwnerTrips): upcoming, past and cancelled trips. The guest is "First
 * L." — never their phone or email (D24); our team handles the contact and assigns the captain.
 */
class BookingController extends Controller
{
    /** Allowed ?tab= values (whitelist). */
    public const TABS = ['upcoming' => 'Upcoming', 'past' => 'Past', 'cancelled' => 'Cancelled'];

    public function index(Request $request, OwnerTrips $trips): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'upcoming';
        $all = $trips->for($request->user());
        $groups = [
            'upcoming' => $all->where('is_upcoming', true)->values(),
            'past' => $all->filter(fn (Fluent $trip) => $trip->status === 'completed' || ($trip->status === 'confirmed' && ! $trip->is_upcoming))->sortByDesc(fn (Fluent $trip) => $trip->starts_at->getTimestamp())->values(),
            'cancelled' => $all->where('status', 'cancelled')->sortByDesc(fn (Fluent $trip) => $trip->starts_at->getTimestamp())->values(),
        ];

        return view('owner.bookings', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'groups' => $groups,
            'list' => $groups[$tab],
            'balances' => ['pending' => (int) $all->where('earning_status', 'pending')->sum('net_cents')],
        ]);
    }
}
