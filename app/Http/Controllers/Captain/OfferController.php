<?php

namespace App\Http\Controllers\Captain;

use App\Http\Controllers\Controller;
use App\Http\Requests\Captain\DeclineOfferRequest;
use App\Models\CaptainTripOffer;
use App\Services\CaptainOfferService;
use App\Support\Captain\CaptainTrips;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Trip offers (`/captain/offers`, PLAN §7.8, 8.2): accept (the first captain gets the trip) or decline. Another
 * captain's offer, or one that is no longer open, is a 404 — the page never says it exists.
 */
class OfferController extends Controller
{
    public function index(Request $request, CaptainTrips $trips): View
    {
        $captain = $request->attributes->get('captain');

        return view('captain.offers', [
            'captain' => $captain,
            'offers' => $trips->openOffers($captain),
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function accept(Request $request, string $offer, CaptainOfferService $offers): RedirectResponse
    {
        $model = $this->find($request, $offer);
        try {
            $booking = $offers->accept($model, $request->attributes->get('captain'));
        } catch (ValidationException $e) {
            return redirect()->route('captain.offers.index')->with('error', $e->validator->errors()->first());
        }

        return redirect()->route('captain.trips.show', $booking)->with('status', 'The trip is yours. See you at the dock!');
    }

    public function decline(DeclineOfferRequest $request, string $offer, CaptainOfferService $offers): RedirectResponse
    {
        $model = $this->find($request, $offer);
        try {
            $offers->decline($model, $request->attributes->get('captain'), $request->validated('reason'));
        } catch (ValidationException $e) {
            return redirect()->route('captain.offers.index')->with('error', $e->validator->errors()->first());
        }

        return redirect()->route('captain.offers.index')->with('status', 'Offer declined. Thanks for letting us know.');
    }

    /** The captain's own offer (any status: the service explains a closed one), else 404. */
    private function find(Request $request, string $ulid): CaptainTripOffer
    {
        return CaptainTripOffer::query()->where('ulid', $ulid)
            ->where('captain_id', $request->attributes->get('captain')->getKey())->firstOrFail();
    }
}
