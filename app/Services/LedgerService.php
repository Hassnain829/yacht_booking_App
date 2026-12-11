<?php

namespace App\Services;

use App\Enums\BoatOwnership;
use App\Enums\BookingItemType;
use App\Enums\BookingStatus;
use App\Enums\LedgerAccount;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\Payee;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\LedgerEntry;
use App\Models\Refund;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;

/**
 * The owners' money (PLAN §7.5–7.6, 7.2; user decision 2026-12-09). The only writer of `ledger_entries`.
 *
 * A paid trip on an owner's boat (written inside ConfirmPaidBooking's transaction, with the booking locked):
 *  - earning: every line paid to the owner — the charter, fuel & cleaning, their own add-ons, their captain;
 *  - commission (−): our commission on the charter only, at the owner's own rate or Settings → commission,
 *    fixed at booking time;
 *  - gratuity: the guest's tip when the owner captains (100% theirs).
 * All pending until 72 h (Settings → payout delay) after the trip ends. A house boat writes nothing: all of its
 * money is the platform's.
 *
 * A refund that succeeded on a cancelled trip (inside RefundService::applyStatus's transaction) takes back the same
 * share of the owner's earnings as the guest got back — the card fee kept counts as given back, since it pays the
 * card processor, not the owner. A refund on a trip that ran (a complaint, goodwill) is the platform's: the team
 * takes money from an owner only on purpose — a complaint deduction (7.4) or an adjustment (7.5).
 *
 * Every entry has a unique key, so a replayed webhook or a retried job never writes it twice.
 */
final class LedgerService
{
    public function __construct(private SettingsService $settings) {}

    /** The owner's earnings from a paid trip (idempotent; nothing for a house boat). */
    public function recordBooking(Booking $booking): void
    {
        $booking->loadMissing(['boat', 'items']);
        $boat = $booking->boat;
        if ($boat === null || $boat->ownership !== BoatOwnership::Owner || $boat->owner_id === null) {
            return;
        }
        $owner = User::withTrashed()->with('ownerProfile')->find($boat->owner_id); // a closed account still earned it
        if ($owner === null) {
            return;
        }
        if (LedgerEntry::query()->where('idempotency_key', $this->key($booking, 'earning'))->exists()) {
            return;
        }

        $lines = $booking->items->filter(fn (BookingItem $item) => $item->payee === Payee::Owner && $item->booking_extension_id === null);
        $gratuity = (int) $lines->where('type', BookingItemType::Gratuity)->sum('amount_cents');
        $earning = (int) $lines->reject(fn (BookingItem $item) => $item->type === BookingItemType::Gratuity)->sum('amount_cents');
        $charter = (int) $lines->where('type', BookingItemType::Charter)->sum('amount_cents');
        $commissionBp = $owner->ownerProfile?->commission_bp ?? (int) $this->settings->get('commission_bp', 2000);
        $commission = (int) round($charter * $commissionBp / 10000);
        $availableAt = CarbonImmutable::parse($booking->ends_at)->addHours(max(0, (int) $this->settings->get('payout_delay_hours', 72)));
        $breakdown = $lines->reject(fn (BookingItem $item) => $item->type === BookingItemType::Gratuity)
            ->groupBy(fn (BookingItem $item) => $item->type->value)->map(fn (Collection $items) => (int) $items->sum('amount_cents'))->all();

        $write = fn (LedgerEntryType $type, int $cents, string $description, array $meta) => $cents === 0 ? null : $this->write($owner, $booking, $type, $cents,
            LedgerEntryStatus::Pending, $availableAt, $description, $this->key($booking, $type->value), $meta);

        $write(LedgerEntryType::Earning, $earning, "Trip {$booking->reference}", ['lines' => $breakdown]);
        $write(LedgerEntryType::Commission, -$commission, 'Commission '.Money::percent($commissionBp).' of the charter', ['commission_bp' => $commissionBp, 'charter_cents' => $charter]);
        $write(LedgerEntryType::Gratuity, $gratuity, 'Gratuity', []);
    }

    /**
     * The owner's share of a refund that succeeded (idempotent). Only a cancelled trip gives back earnings, in the
     * same share as the guest got back over all its refunds (never more than the trip earned).
     */
    public function recordRefund(Refund $refund, Booking $booking): void
    {
        if ($refund->status !== RefundStatus::Succeeded || $booking->status !== BookingStatus::Cancelled || $booking->amount_paid_cents <= 0) {
            return;
        }
        $key = 'refund:'.$refund->getKey().':reversal';
        if (LedgerEntry::query()->where('idempotency_key', $key)->exists()) {
            return;
        }
        $entries = LedgerEntry::query()->where('booking_id', $booking->getKey())->where('account_type', LedgerAccount::Owner)
            ->whereIn('type', LedgerEntryType::tripTypes())->where('status', '!=', LedgerEntryStatus::Reversed)->get();
        $earning = $entries->firstWhere('type', LedgerEntryType::Earning);
        if ($earning === null) {
            return; // nothing was earned (a house boat, or a trip never confirmed)
        }

        $base = (int) $entries->filter(fn (LedgerEntry $entry) => $entry->type !== LedgerEntryType::RefundReversal)->sum('amount_cents');
        $reversed = -(int) $entries->where('type', LedgerEntryType::RefundReversal)->sum('amount_cents');
        $returned = (int) Refund::query()->where('booking_id', $booking->getKey())->where('status', RefundStatus::Succeeded)
            ->get(['amount_cents', 'fee_cents'])->sum(fn (Refund $item) => $item->amount_cents + (int) $item->fee_cents);
        $target = $base <= 0 ? 0 : min($base, (int) round($base * min($returned, $booking->amount_paid_cents) / $booking->amount_paid_cents));
        $reverse = $target - $reversed;
        if ($reverse <= 0) {
            return;
        }

        // It follows the earnings it takes back: still pending → released with them; on hold → held; else at once.
        $status = in_array($earning->status, [LedgerEntryStatus::Pending, LedgerEntryStatus::OnHold], true) ? $earning->status : LedgerEntryStatus::Available;
        $this->write($earning->account, $booking, LedgerEntryType::RefundReversal, -$reverse, $status,
            $status === LedgerEntryStatus::Pending ? $earning->available_at : null,
            "Guest refund on trip {$booking->reference}", $key, ['refund_cents' => $refund->amount_cents, 'returned_cents' => $returned], $refund);
    }

    /**
     * An owner's balances (PLAN §7.6): pending, available to withdraw (it can go below zero after a deduction, and
     * future earnings pay it back), on hold, paid out, and the next time pending money is released.
     *
     * @return array{pending: int, available: int, on_hold: int, paid: int, next_release: ?CarbonImmutable}
     */
    public function balances(User $user, LedgerAccount $account = LedgerAccount::Owner): array
    {
        $sums = LedgerEntry::query()->of($user, $account)->where('status', '!=', LedgerEntryStatus::Reversed)
            ->selectRaw('status, type, SUM(amount_cents) as total')->groupBy('status', 'type')->get();
        $sum = fn (array $statuses, ?LedgerEntryType $type = null) => (int) $sums
            ->filter(fn ($row) => in_array($row->status, $statuses, true) && ($type === null || $row->type === $type))->sum('total');
        $next = LedgerEntry::query()->of($user, $account)->where('status', LedgerEntryStatus::Pending)->where('amount_cents', '>', 0)
            ->whereNotNull('available_at')->orderBy('available_at')->value('available_at');

        return [
            'pending' => $sum([LedgerEntryStatus::Pending]),
            'available' => $sum(LedgerEntryStatus::settled()),
            'on_hold' => $sum([LedgerEntryStatus::OnHold]),
            'paid' => -$sum([LedgerEntryStatus::Paid], LedgerEntryType::Payout),
            'next_release' => $next === null ? null : CarbonImmutable::parse($next),
        ];
    }

    /**
     * The owner's statement, newest first: one row per trip (its earnings, commission, gratuity and refunds
     * together), then every other entry on its own (deductions, adjustments, withdrawals).
     *
     * @return Collection<int, Fluent>
     */
    public function statement(User $user, LedgerAccount $account = LedgerAccount::Owner): Collection
    {
        $tz = config('app.display_timezone');
        $entries = LedgerEntry::query()->of($user, $account)->where('status', '!=', LedgerEntryStatus::Reversed)
            ->with(['booking.boat', 'booking.experience'])->orderBy('id')->get();
        [$trips, $others] = $entries->partition(fn (LedgerEntry $entry) => $entry->booking_id !== null && in_array($entry->type, LedgerEntryType::tripTypes(), true));

        $rows = $trips->groupBy('booking_id')->map(function (Collection $group) use ($tz) {
            $booking = $group->first()->booking;
            $earning = $group->firstWhere('type', LedgerEntryType::Earning) ?? $group->first();
            $gross = (int) $group->whereIn('type', [LedgerEntryType::Earning, LedgerEntryType::Gratuity])->sum('amount_cents');
            $commission = -(int) $group->where('type', LedgerEntryType::Commission)->sum('amount_cents');
            $refunded = -(int) $group->where('type', LedgerEntryType::RefundReversal)->sum('amount_cents');
            $net = (int) $group->sum('amount_cents');
            $status = $earning->status;
            $fullyRefunded = $refunded > 0 && $net <= 0;
            $detail = array_filter([
                $booking->boat?->title,
                $booking->hours.' hrs',
                money($gross, 'never').' gross − '.money($commission, 'never').' commission',
                $refunded > 0 ? 'cancelled · '.money($refunded, 'never').' refunded' : null,
            ]);

            return new Fluent([
                'date' => CarbonImmutable::parse($booking->starts_at)->setTimezone($tz),
                'kind' => 'trip',
                'title' => $booking->experience?->name ?? 'Private charter',
                'detail' => implode(' · ', $detail),
                'ref' => $booking->reference,
                'amount_cents' => $net,
                'status' => $fullyRefunded ? 'refunded' : $status->value,
                'status_label' => $fullyRefunded ? 'Refunded' : $status->label(),
                'status_class' => $fullyRefunded ? 'bg-red-100 text-red-700' : $status->badge(),
                'available_at' => $status === LedgerEntryStatus::Pending && ! $fullyRefunded ? $earning->available_at?->setTimezone($tz) : null,
            ]);
        })->values();

        $rows = $rows->concat($others->map(fn (LedgerEntry $entry) => new Fluent([
            'date' => $entry->created_at->setTimezone($tz),
            'kind' => $entry->type->value,
            'title' => $entry->type->label(),
            'detail' => $entry->description,
            'ref' => $entry->booking?->reference ?? '',
            'amount_cents' => $entry->amount_cents,
            'status' => $entry->status->value,
            'status_label' => $entry->status->label(),
            'status_class' => $entry->status->badge(),
            'available_at' => $entry->status === LedgerEntryStatus::Pending ? $entry->available_at?->setTimezone($tz) : null,
        ])));

        return $rows->sortByDesc(fn (Fluent $row) => $row->date->getTimestamp())->values();
    }

    private function key(Booking $booking, string $part): string
    {
        return 'booking:'.$booking->getKey().':'.$part;
    }

    /** @param  array<string, mixed>  $meta */
    private function write(User $account, ?Booking $booking, LedgerEntryType $type, int $cents, LedgerEntryStatus $status, ?CarbonImmutable $availableAt, string $description, string $key, array $meta, ?Refund $refund = null, ?User $by = null): LedgerEntry
    {
        return tap((new LedgerEntry)->forceFill([
            'account_type' => LedgerAccount::Owner,
            'account_id' => $account->getKey(),
            'booking_id' => $booking?->getKey(),
            'refund_id' => $refund?->getKey(),
            'type' => $type,
            'amount_cents' => $cents,
            'status' => $status,
            'available_at' => $availableAt,
            'description' => mb_substr($description, 0, 255),
            'created_by' => $by?->getKey(),
            'meta' => $meta === [] ? null : $meta,
            'idempotency_key' => $key,
        ]))->save();
    }
}
