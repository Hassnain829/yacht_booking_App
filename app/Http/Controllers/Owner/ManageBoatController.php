<?php

namespace App\Http\Controllers\Owner;

use App\Enums\CaptainSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\AvailabilitySettingsRequest;
use App\Http\Requests\Owner\BoatDayRequest;
use App\Http\Requests\Owner\BoatPauseRequest;
use App\Http\Requests\Owner\BoatUnblockRequest;
use App\Http\Requests\Owner\OwnerAddonRequest;
use App\Http\Requests\Owner\PricingSettingsRequest;
use App\Http\Requests\Owner\RemoveAddonRequest;
use App\Http\Resources\Owner\BlockedDayResource;
use App\Models\Addon;
use App\Models\Boat;
use App\Models\BoatBlock;
use App\Services\ListingReviewService;
use App\Services\OwnerBoatService;
use App\Services\SettingsService;
use App\Support\Listing\ListingOptions;
use App\Support\Listing\ListingState;
use App\Support\Listing\SuggestedPricing;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Manage a boat (PLAN 6.5, Boatsetter's tabs): Calendar (owner.calendar), Availability, Durations & pricing, Add-ons,
 * and the listing itself (the wizard, edit mode); pause / unpause. The owner's own live boat only (else 404). Prices
 * wait for the team (6.6); the rest is live at once. Everything goes through OwnerBoatService.
 */
class ManageBoatController extends Controller
{
    public function availability(Request $request, Boat $boat): View
    {
        Gate::authorize('manageListing', $boat);
        $boat->load('availabilityRules');

        return view('owner.manage.availability', $this->frame($boat, 'availability') + [
            'days' => ListingState::availability($boat)['days'],
            'notice' => ListingOptions::keyFor('advance_notice', $boat->advance_notice_minutes) ?? '1h',
            'multiple' => $boat->allow_multiple_bookings,
            'buffer' => ListingOptions::keyFor('buffers', $boat->buffer_minutes) ?? '1h',
        ]);
    }

    public function updateAvailability(AvailabilitySettingsRequest $request, Boat $boat, OwnerBoatService $owners): RedirectResponse
    {
        $owners->saveAvailability($boat, $request->user(), $request->days(), (string) $request->validated('advance_notice'), $request->validated('allow') === 'yes', $request->validated('buffer'));

        return redirect()->route('owner.boats.availability', $boat)->with('status', 'Availability saved. Guests see it right away.');
    }

    public function pricing(Request $request, Boat $boat, SettingsService $settings): View
    {
        Gate::authorize('manageListing', $boat);
        $boat->load('owner.ownerProfile');
        $staged = $boat->pending_changes['packagePricing'] ?? null;
        $lengths = config('listing.durations');
        [$mode, $durations, $minHours, $hourly, $markup, $cleaning, $prices, $captainPrices] = $staged ?? [
            $boat->pricing_mode ?? 'custom',
            array_map('intval', $boat->durations ?? []),
            (int) $boat->min_hours,
            (int) $boat->hourly_rate_cents,
            max(0, (int) ($boat->weekend_multiplier_bp ?? 10000) - 10000),
            (int) $boat->cleaning_fee_cents,
            $boat->duration_prices ?? [],
            $boat->captain_prices ?? [],
        ];

        return view('owner.manage.pricing', $this->frame($boat, 'pricing') + [
            'pricingData' => [
                'lengths' => $lengths,
                'mode' => $mode,
                'durations' => array_map('intval', $durations),
                'minHours' => (int) $minHours,
                'hourly' => Money::input((int) $hourly),
                'markupBp' => (int) $markup,
                'markups' => config('listing.pricing.weekend_markups_bp'),
                'cleaning' => $cleaning ? Money::input((int) $cleaning) : '',
                'prices' => collect($lengths)->mapWithKeys(fn (int $hours) => [$hours => isset($prices[$hours]) ? Money::input((int) $prices[$hours]) : ($hourly ? Money::input((int) $hourly * $hours) : '')])->all(),
                'captainPrices' => collect($lengths)->mapWithKeys(fn (int $hours) => [$hours => isset($captainPrices[$hours]) ? Money::input((int) $captainPrices[$hours]) : ''])->all(),
                'suggested' => collect(SuggestedPricing::packages($boat, $lengths))->map(fn (int $cents) => Money::input($cents))->all(),
                'suggestedHourly' => Money::input(SuggestedPricing::hourlyCents($boat->length_ft)),
                'ownerCaptain' => $boat->captain_source === CaptainSource::Owner,
                'commissionBp' => $boat->owner?->ownerProfile?->commission_bp ?? (int) $settings->get('commission_bp', 2000),
            ],
            'staged' => $staged !== null,
        ]);
    }

    public function updatePricing(PricingSettingsRequest $request, Boat $boat, OwnerBoatService $owners): RedirectResponse
    {
        $owners->savePricing($boat, $request->user(), $request->mode(), $request->durations(), $request->minHours(), $request->hourlyCents(),
            $request->weekendMarkupBp(), $request->cleaningCents(), $request->prices(), $request->prices('captain_prices'));

        return redirect()->route('owner.boats.pricing', $boat)->with('status', 'Your new prices are with our team. Guests see them once they are approved.');
    }

    public function addons(Request $request, Boat $boat): View
    {
        Gate::authorize('manageListing', $boat);
        $editing = is_string($request->query('edit')) ? $boat->addons()->where('slug', $request->query('edit'))->first() : null;

        return view('owner.manage.addons', $this->frame($boat, 'addons') + [
            'addons' => $boat->addons()->get(),
            'editing' => $editing,
            'types' => config('listing.addon_types'),
            'units' => OwnerBoatService::addonUnits(),
        ]);
    }

    public function storeAddon(OwnerAddonRequest $request, Boat $boat, OwnerBoatService $owners): RedirectResponse
    {
        $addon = $owners->saveAddon($boat, null, $request->addon(), $request->user());

        return redirect()->route('owner.boats.addons', $boat)->with('status', "\"{$addon->name}\" is added to your boat's checkout.");
    }

    public function updateAddon(OwnerAddonRequest $request, Boat $boat, string $addon, OwnerBoatService $owners): RedirectResponse
    {
        $saved = $owners->saveAddon($boat, $this->addon($boat, $addon), $request->addon(), $request->user());

        return redirect()->route('owner.boats.addons', $boat)->with('status', "\"{$saved->name}\" is saved.");
    }

    public function destroyAddon(RemoveAddonRequest $request, Boat $boat, string $addon, OwnerBoatService $owners): RedirectResponse
    {
        $owners->removeAddon($boat, $this->addon($boat, $addon), $request->user());

        return redirect()->route('owner.boats.addons', $boat)->with('status', 'The add-on is removed.');
    }

    public function status(BoatPauseRequest $request, Boat $boat, ListingReviewService $review): RedirectResponse
    {
        $review->setPaused($boat, $request->user(), $request->pausing());

        return back()->with('status', $request->pausing() ? 'Your boat is paused: it is off the site until you unpause it.' : 'Your boat is back on the site.');
    }

    public function storeBlock(BoatDayRequest $request, Boat $boat, OwnerBoatService $owners): JsonResponse
    {
        return (new BlockedDayResource($owners->blockDay($boat, $request->user(), $request->day(), $request->reason())))->response()->setStatusCode(201);
    }

    public function destroyBlock(BoatUnblockRequest $request, Boat $boat, string $block, OwnerBoatService $owners): JsonResponse
    {
        $owners->unblock($boat, BoatBlock::query()->where('boat_id', $boat->getKey())->where('ulid', $block)->firstOrFail(), $request->user());

        return response()->json(['data' => ['removed' => true]]);
    }

    /** One of this boat's own add-ons (another boat's → 404). */
    private function addon(Boat $boat, string $slug): Addon
    {
        return $boat->addons()->where('slug', $slug)->firstOrFail();
    }

    /** @return array<string, mixed> the header and tabs every Manage page shows */
    private function frame(Boat $boat, string $tab): array
    {
        return ['boat' => $boat, 'tab' => $tab, 'pending' => array_keys($boat->pending_changes ?? [])];
    }
}
