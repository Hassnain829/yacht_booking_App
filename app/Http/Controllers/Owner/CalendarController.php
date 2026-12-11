<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\Owner\BlockedDayResource;
use App\Models\Boat;
use App\Models\BoatBlock;
use App\Services\ListingWizard;
use App\Support\Owner\OwnerTrips;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Fluent;
use Illuminate\View\View;

/**
 * The calendar of one of the owner's live boats (real since 6.5 / 6.6): its trips and blocked days, rendered by
 * pages/owner-calendar.js, which blocks / unblocks days through Manage a boat (POST / DELETE …/blocks).
 */
class CalendarController extends Controller
{
    public function index(Request $request, OwnerTrips $trips): View
    {
        $boats = Boat::query()->where('owner_id', $request->user()->getKey())->whereIn('status', ListingWizard::LIVE)->orderBy('title')->get();
        $wanted = $request->query('boat');
        $boat = (is_string($wanted) ? $boats->firstWhere('ulid', $wanted) : null) ?? $boats->first();
        $tz = config('app.display_timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();

        $calendar = $boat ? [
            'boat' => $boat->ulid,
            'today' => $today->toDateString(),
            'bookings' => $trips->for($request->user(), $boat->getKey())
                ->filter(fn (Fluent $trip) => $trip->status !== 'cancelled')
                ->map(fn (Fluent $trip) => [
                    'date' => $trip->starts_at->toDateString(),
                    'start' => $trip->starts_at->format('H:i'),
                    'end' => $trip->ends_at->format('H:i'),
                    'ref' => $trip->ref,
                    'experience' => $trip->experience,
                    'guests' => $trip->guests,
                    'customer' => $trip->customer,
                    'captain' => $trip->captain,
                ])->values(),
            'blocks' => BoatBlock::query()->where('boat_id', $boat->getKey())->where('ends_at', '>', $today->subMonths(3)->utc())->orderBy('starts_at')->get()
                ->flatMap(function (BoatBlock $block) use ($tz, $request) {
                    $day = $block->starts_at->setTimezone($tz)->startOfDay();
                    $last = $block->ends_at->setTimezone($tz)->subSecond()->startOfDay();
                    $item = (new BlockedDayResource($block))->toArray($request);
                    $days = [];
                    for ($i = 0; $day->lte($last) && $i < 400; $day = $day->addDay(), $i++) {
                        $days[] = ['date' => $day->toDateString()] + $item;
                    }

                    return $days;
                })->values(),
            'bookingsUrl' => route('owner.bookings.index'),
            'urls' => [
                'block' => route('owner.boats.blocks.store', $boat),
                'unblock' => route('owner.boats.blocks.destroy', [$boat, str_repeat('0', 26)]), // the block's id goes in its place,
            ],
        ] : null;

        return view('owner.calendar', [
            'boats' => $boats->map(fn (Boat $item) => new Fluent(['ulid' => $item->ulid, 'short_title' => $item->title])),
            'boat' => $boat ? new Fluent(['ulid' => $boat->ulid, 'short_title' => $boat->title]) : null,
            'calendar' => $calendar,
        ]);
    }
}
