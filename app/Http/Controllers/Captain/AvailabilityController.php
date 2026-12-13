<?php

namespace App\Http\Controllers\Captain;

use App\Http\Controllers\Controller;
use App\Http\Requests\Captain\DaysOffRequest;
use App\Models\CaptainUnavailability;
use App\Services\CaptainAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Days off (`/captain/availability`, PLAN §6.4, 8.1): offers never reach a captain on a day they marked off. */
class AvailabilityController extends Controller
{
    public function index(Request $request): View
    {
        $captain = $request->attributes->get('captain');

        return view('captain.availability', [
            'captain' => $captain,
            'daysOff' => $captain->unavailability()->where('ends_at', '>', now())->limit(200)->get(),
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function store(DaysOffRequest $request, CaptainAccountService $accounts): RedirectResponse
    {
        $accounts->addDaysOff($request->attributes->get('captain'), $request->validated('first_day'), $request->validated('last_day'), $request->validated('reason'), $request->user());

        return redirect()->route('captain.availability')->with('status', 'Days off saved. You won\'t get offers on those days.');
    }

    public function destroy(Request $request, string $day, CaptainAccountService $accounts): RedirectResponse
    {
        $off = CaptainUnavailability::query()->where('ulid', $day)->where('captain_id', $request->attributes->get('captain')->getKey())->firstOrFail();
        $accounts->removeDaysOff($off, $request->user());

        return redirect()->route('captain.availability')->with('status', 'Days off removed.');
    }
}
