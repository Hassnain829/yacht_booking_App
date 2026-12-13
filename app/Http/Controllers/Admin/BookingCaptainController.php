<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignCaptainRequest;
use App\Http\Requests\Admin\RemoveCaptainRequest;
use App\Http\Requests\Admin\RequestCaptainsRequest;
use App\Models\Booking;
use App\Models\Captain;
use App\Services\CaptainOfferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A booking's captain (Admin → Bookings → a booking, PLAN §7.8, 8.2): request captains (offers, the first to accept
 * gets the trip), withdraw open offers, give the trip to one captain directly, resend the assignment, or take the trip
 * off its captain (sensitive). Every change goes through CaptainOfferService.
 */
class BookingCaptainController extends Controller
{
    public function request(RequestCaptainsRequest $request, Booking $booking, CaptainOfferService $offers): RedirectResponse
    {
        $sent = $this->captainsBag(fn () => $offers->request($booking, $request->user(), $request->captainUlids(), (int) $request->validated('hours')));

        return $this->back($booking, $sent === 1 ? 'Offer sent to 1 captain.' : "Offers sent to {$sent} captains. The first to accept gets the trip.");
    }

    public function withdraw(Request $request, Booking $booking, CaptainOfferService $offers): RedirectResponse
    {
        Gate::authorize('assign-captains');
        $count = $offers->withdraw($booking, $request->user());

        return $this->back($booking, $count === 0 ? 'There were no open offers.' : "{$count} open ".str('offer')->plural($count).' withdrawn.');
    }

    public function assign(AssignCaptainRequest $request, Booking $booking, CaptainOfferService $offers): RedirectResponse
    {
        $captain = Captain::query()->where('ulid', $request->validated('captain'))->firstOrFail();
        $this->captainsBag(fn () => $offers->assign($booking, $captain, $request->user()));

        return $this->back($booking, "{$captain->name} has the trip and was told. They'll acknowledge it from their dashboard.");
    }

    public function resend(Request $request, Booking $booking, CaptainOfferService $offers): RedirectResponse
    {
        Gate::authorize('assign-captains');
        $this->captainsBag(fn () => $offers->resend($booking, $request->user()));

        return $this->back($booking, 'The assignment was sent to the captain again.');
    }

    public function remove(RemoveCaptainRequest $request, Booking $booking, CaptainOfferService $offers): RedirectResponse
    {
        $offers->remove($booking, $request->user(), $request->reason());

        return $this->back($booking, 'The captain was taken off this trip and told.');
    }

    /** Service errors go back in the "captains" bag (the Captain card shows them). */
    private function captainsBag(callable $action): mixed
    {
        try {
            return $action();
        } catch (ValidationException $e) {
            throw $e->errorBag('captains');
        }
    }

    private function back(Booking $booking, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.bookings.show', $booking->reference).'#captain')->with('status', $message);
    }
}
