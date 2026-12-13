<?php

namespace App\Http\Controllers\Captain;

use App\Http\Controllers\Controller;
use App\Http\Requests\Captain\ReleaseTripRequest;
use App\Models\Booking;
use App\Services\CaptainOfferService;
use App\Support\Captain\CaptainTrips;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The captain's trips (`/captain/trips`, PLAN §7.8, R6, 8.2): upcoming and past, one trip, Acknowledge, and giving a
 * trip back (R12). A trip they are not down for (or hold no open offer for) is a 404.
 */
class TripController extends Controller
{
    public function index(Request $request, CaptainTrips $trips): View
    {
        $captain = $request->attributes->get('captain');
        $tab = $request->query('tab') === 'past' ? 'past' : 'upcoming';

        return view('captain.trips', [
            'captain' => $captain,
            'tab' => $tab,
            'trips' => $tab === 'past' ? $trips->past($captain) : $trips->upcoming($captain),
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function show(Request $request, string $booking, CaptainTrips $trips): View
    {
        $captain = $request->attributes->get('captain');
        $trip = $trips->find($captain, $booking);
        abort_if($trip === null, 404);

        return view('captain.trip', [
            'captain' => $captain,
            'trip' => $trip,
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function acknowledge(Request $request, string $booking, CaptainOfferService $offers): RedirectResponse
    {
        $model = $this->mine($request, $booking);
        try {
            $offers->acknowledge($model, $request->attributes->get('captain'));
        } catch (ValidationException $e) {
            abort(404);
        }

        return redirect()->route('captain.trips.show', $model)->with('status', 'Thanks — our team can see you have it.');
    }

    public function release(ReleaseTripRequest $request, string $booking, CaptainOfferService $offers): RedirectResponse
    {
        $model = $this->mine($request, $booking);
        try {
            $offers->release($model, $request->attributes->get('captain'), trim((string) $request->validated('reason')));
        } catch (ValidationException $e) {
            throw $e->errorBag('release');
        }

        return redirect()->route('captain.trips.index')->with('status', "You gave back {$model->reference}. Our team will find another captain.");
    }

    /** A trip the captain is down for, else 404. */
    private function mine(Request $request, string $ulid): Booking
    {
        return Booking::query()->where('ulid', $ulid)->where('captain_id', $request->attributes->get('captain')->getKey())->firstOrFail();
    }
}
