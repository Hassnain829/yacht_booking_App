<?php

namespace App\Services;

use App\Enums\AddonUnit;
use App\Enums\BlockType;
use App\Models\Addon;
use App\Models\Boat;
use App\Models\BoatBlock;
use App\Models\Booking;
use App\Models\User;
use App\Support\Listing\SuggestedPricing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manage a boat (PLAN 6.5) — the owner's own live boat, everything audit-logged:
 *  - availability (start times, notice, trips a day) and the calendar's blocked days: live at once;
 *  - durations & pricing (Suggested from our table, or Custom; the owner captain's price per length): it waits for the
 *    team like every price change on a live boat (ListingWizard::GATED → ListingReviewService::submitChanges);
 *  - the owner's own add-ons, offered at the boat's checkout and paid to the owner: live at once (the team can see
 *    and hide them).
 */
class OwnerBoatService
{
    public function __construct(
        private ListingWizard $wizard,
        private ListingReviewService $review,
        private BoatService $boats,
        private AuditService $audit,
    ) {}

    /** @param  array<string, array{on: bool, start: string, end: string}>  $days */
    public function saveAvailability(Boat $boat, User $owner, array $days, string $notice, bool $multiple, ?string $buffer): void
    {
        DB::transaction(function () use ($boat, $owner, $days, $notice, $multiple, $buffer) {
            $before = $boat->only(['advance_notice_minutes', 'allow_multiple_bookings', 'buffer_minutes']);
            $this->wizard->availability($boat, 'custom', $days);
            $this->wizard->advance($boat, $notice);
            $this->wizard->multi($boat, $multiple, $buffer);
            $this->audit->record('boat.availability_changed', $boat, $before, $boat->only(['advance_notice_minutes', 'allow_multiple_bookings', 'buffer_minutes']) + ['days' => array_keys(array_filter($days, fn (array $day) => $day['on']))], actor: $owner);
        });
    }

    /**
     * @param  list<int>  $durations
     * @param  array<int, int>  $prices  hours → cents (Custom)
     * @param  array<int, int>  $captainPrices  hours → cents (the owner's captain)
     */
    public function savePricing(Boat $boat, User $owner, string $mode, array $durations, int $minHours, int $hourlyCents, int $weekendMarkupBp, int $cleaningCents, array $prices, array $captainPrices): Boat
    {
        if ($mode === 'suggested') {
            $prices = SuggestedPricing::packages($boat, $durations);
            $hourlyCents = SuggestedPricing::hourlyCents($boat->length_ft);
        }

        return DB::transaction(function () use ($boat, $owner, $mode, $durations, $minHours, $hourlyCents, $weekendMarkupBp, $cleaningCents, $prices, $captainPrices) {
            $this->wizard->packagePricing($boat, $mode, $durations, $minHours, $hourlyCents, $weekendMarkupBp, $cleaningCents, $prices, $captainPrices);

            return $this->review->submitChanges($boat, $owner); // a live boat's price waits for the team
        });
    }

    /** A whole day the boat can't be booked (Chicago time). Not on a day with a trip, and once per day. */
    public function blockDay(Boat $boat, User $owner, CarbonImmutable $day, ?string $reason): BoatBlock
    {
        $start = $day->setTimezone(config('app.display_timezone'))->startOfDay();
        $end = $start->addDay();

        return DB::transaction(function () use ($boat, $owner, $start, $end, $reason) {
            Boat::query()->whereKey($boat->getKey())->lockForUpdate()->first(); // the booking lock (HoldTrip takes it too)
            $trips = Booking::query()->where('boat_id', $boat->getKey())->takingTime()->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())->exists();
            if ($trips) {
                throw ValidationException::withMessages(['date' => 'This day has a trip, so it can\'t be blocked.']);
            }
            if (BoatBlock::query()->overlapping($boat, $start->utc(), $end->utc())->exists()) {
                throw ValidationException::withMessages(['date' => 'This day is blocked already.']);
            }

            return $this->boats->addBlock($boat, $start, $end, BlockType::OwnerBlock, $reason, $owner);
        });
    }

    /** Only the owner's own blocks; maintenance, weather and the team's blackouts stay. */
    public function unblock(Boat $boat, BoatBlock $block, User $owner): void
    {
        if ($block->type !== BlockType::OwnerBlock) {
            throw ValidationException::withMessages(['block' => 'Our team set this block. Contact us to change it.']);
        }
        $this->boats->deleteBlock($boat, $block, $owner);
        PublicCatalog::flushAfterCommit();
    }

    /** @param  array{type: string, name: string, description: ?string, price_cents: int, unit: string, max_quantity: int, is_active: bool}  $data */
    public function saveAddon(Boat $boat, ?Addon $addon, array $data, User $owner): Addon
    {
        return DB::transaction(function () use ($boat, $addon, $data, $owner) {
            $isNew = $addon === null;
            $addon ??= (new Addon)->forceFill(['boat_id' => $boat->getKey(), 'slug' => 'own-'.Str::lower((string) Str::ulid()), 'sort' => (int) $boat->addons()->max('sort') + 1]);
            $before = $isNew ? [] : $addon->only(array_keys($data));
            $addon->fill($data + ['icon' => config('listing.addon_types')[$data['type']][1] ?? 'gift'])->save();
            $this->audit->record($isNew ? 'boat.addon_added' : 'boat.addon_changed', $boat, $before, $addon->only(array_keys($data)) + ['addon' => $addon->slug], actor: $owner);

            return $addon;
        });
    }

    /** Off the boat's checkout for good; bookings that had it keep their lines (the add-on stays in the Trash). */
    public function removeAddon(Boat $boat, Addon $addon, User $owner): void
    {
        DB::transaction(function () use ($boat, $addon, $owner) {
            $addon->delete();
            $this->audit->record('boat.addon_removed', $boat, ['addon' => $addon->slug, 'name' => $addon->name], [], actor: $owner);
        });
    }

    /** @return array<string, string> unit value → label, for the add-on form */
    public static function addonUnits(): array
    {
        return collect(AddonUnit::cases())->mapWithKeys(fn (AddonUnit $unit) => [$unit->value => ucfirst($unit->label())])->all();
    }
}
