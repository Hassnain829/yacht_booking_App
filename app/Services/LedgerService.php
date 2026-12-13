<?php

namespace App\Services;

use App\Enums\BoatOwnership;
use App\Enums\BookingItemType;
use App\Enums\BookingStatus;
use App\Enums\CaptainSource;
use App\Enums\ComplaintStatus;
use App\Enums\LedgerAccount;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\Payee;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\BookingComplaint;
use App\Models\BookingExtension;
use App\Models\BookingItem;
use App\Models\Captain;
use App\Models\Dispute;
use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Models\Refund;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
 * Pending money becomes available 72 h after the trip (`ledger:release`, hourly, 7.3) — a trip's entries together,
 * and not while a report on it is open, a refund on it is waiting or a chargeback on it is open. A guest's report
 * (7.4) puts the trip's earnings on hold; the admin's decision lets them go again (back to pending, released by the
 * same job) and may take a deduction (−), released with them.
 *
 * A withdrawal (7.5) reserves its amount at once (a − `payout` entry, counted as available, so it can't be asked
 * for twice); it becomes `paid` when the money is sent, or is reversed when the team rejects the withdrawal. The
 * team's adjustments (+ / −, 7.5) are available at once.
 *
 * Captains (8.4, D29) — account_type `captain`, the captain's login: when a trip one of our captains drove ends
 * (completed, or a no-show — they were at the dock), their pay fixed at assignment (`bookings.captain_pay_cents`)
 * and the guest's gratuity (the lines paid to the captain) are written, pending until the same 72 h after the trip,
 * released with the trip by `ledger:release` (so an open report keeps them waiting too). A report about our captain
 * can take a deduction from that trip's pay (D29). The team pays captains by bank transfer and records it (a paid
 * `payout`, D31); corrections are adjustments. An owner-captained trip writes nothing for captains.
 *
 * Every entry has a unique key, so a replayed webhook or a retried job never writes it twice.
 */
final class LedgerService
{
    private const EMPTY_BALANCES = ['pending' => 0, 'available' => 0, 'on_hold' => 0, 'paid' => 0, 'in_progress' => 0];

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
     * 8.4: our captain's pay for a trip that ran (completed or no-show), inside the transaction that ended it, the
     * booking locked. Idempotent; nothing when the owner captained, no captain was down for it, or they have no login.
     */
    public function recordCaptainTrip(Booking $booking): void
    {
        if ($booking->captain_id === null || $booking->captain_source !== CaptainSource::Platform
            || ! in_array($booking->status, [BookingStatus::Completed, BookingStatus::NoShow], true)) {
            return;
        }
        $captain = Captain::withTrashed()->find($booking->captain_id);
        $user = $captain?->user_id === null ? null : User::withTrashed()->find($captain->user_id);
        if ($user === null || LedgerEntry::query()->where('idempotency_key', $this->key($booking, 'captain-earning'))->exists()) {
            return;
        }

        $booking->loadMissing('items');
        $availableAt = CarbonImmutable::parse($booking->ends_at)->addHours(max(0, (int) $this->settings->get('payout_delay_hours', 72)));
        $pay = (int) ($booking->captain_pay_cents ?? 0);
        $gratuity = (int) $booking->items->filter(fn (BookingItem $item) => $item->payee === Payee::Captain && $item->type === BookingItemType::Gratuity)
            ->sum('amount_cents'); // extensions' gratuity included (8.5)

        $this->write($user, $booking, LedgerEntryType::Earning, $pay, LedgerEntryStatus::Pending, $availableAt,
            "Trip {$booking->reference}", $this->key($booking, 'captain-earning'), ['captain' => $captain->ulid, 'hours' => (int) $booking->hours], account: LedgerAccount::Captain);
        if ($gratuity > 0) {
            $this->write($user, $booking, LedgerEntryType::Gratuity, $gratuity, LedgerEntryStatus::Pending, $availableAt,
                'Gratuity', $this->key($booking, 'captain-gratuity'), [], account: LedgerAccount::Captain);
        }
    }

    /**
     * 8.5: the owner's share of a paid trip extension (inside ConfirmPaidExtension's transaction, the booking locked),
     * like recordBooking: its owner lines, our commission on its charter at the rate the trip was booked with, and the
     * owner-captain's gratuity — pending until 72 h after the trip's new end. Idempotent; nothing for a house boat.
     * (Our captain's share is their trip pay, which the extension already raised: recordCaptainTrip.)
     */
    public function recordExtension(BookingExtension $extension, Booking $booking): void
    {
        $booking->loadMissing('boat');
        $boat = $booking->boat;
        if ($boat === null || $boat->ownership !== BoatOwnership::Owner || $boat->owner_id === null) {
            return;
        }
        $owner = User::withTrashed()->with('ownerProfile')->find($boat->owner_id);
        $key = fn (string $part) => 'extension:'.$extension->getKey().':'.$part;
        if ($owner === null || LedgerEntry::query()->where('idempotency_key', $key('earning'))->exists()) {
            return;
        }
        $lines = collect((array) $extension->lines)->filter(fn (array $line) => ($line['payee'] ?? null) === Payee::Owner->value);
        $gratuity = (int) $lines->where('type', BookingItemType::Gratuity->value)->sum('amount_cents');
        $earning = (int) $lines->where('type', '!=', BookingItemType::Gratuity->value)->sum('amount_cents');
        $charter = (int) $lines->where('type', BookingItemType::Charter->value)->sum('amount_cents');
        $bookedBp = (array) (LedgerEntry::query()->where('idempotency_key', $this->key($booking, 'commission'))->first()?->meta ?? []);
        $commissionBp = (int) (($bookedBp['commission_bp'] ?? null) ?? $owner->ownerProfile?->commission_bp ?? $this->settings->get('commission_bp', 2000));
        $commission = (int) round($charter * $commissionBp / 10000);
        $availableAt = CarbonImmutable::parse($extension->new_ends_at)->addHours(max(0, (int) $this->settings->get('payout_delay_hours', 72)));
        $hours = $extension->hours.' '.($extension->hours === 1 ? 'hour' : 'hours');

        foreach ([
            [LedgerEntryType::Earning, $earning, "Trip {$booking->reference}: extended {$hours}", 'earning'],
            [LedgerEntryType::Commission, -$commission, 'Commission '.Money::percent($commissionBp).' of the extra charter', 'commission'],
            [LedgerEntryType::Gratuity, $gratuity, 'Gratuity (extension)', 'gratuity'],
        ] as [$type, $cents, $description, $part]) {
            if ($cents !== 0) {
                $this->write($owner, $booking, $type, $cents, LedgerEntryStatus::Pending, $availableAt, $description, $key($part), ['extension' => $extension->ulid]);
            }
        }
    }

    /** D29: what a deduction from our captain can take at most — their pay and gratuity for that trip. */
    public function captainDeductibleCents(Booking $booking): int
    {
        return max(0, (int) LedgerEntry::query()->where('booking_id', $booking->getKey())->where('account_type', LedgerAccount::Captain)
            ->whereIn('type', LedgerEntryType::tripTypes())->where('status', '!=', LedgerEntryStatus::Reversed)->sum('amount_cents'));
    }

    /**
     * D29: a deduction from our captain's pay after a report about them (inside ComplaintService's transaction). It
     * waits with the trip's pay and is released with it, like an owner's deduction.
     */
    public function deductCaptain(BookingComplaint $complaint, Booking $booking, int $cents, User $admin, string $note): LedgerEntry
    {
        $earning = LedgerEntry::query()->where('booking_id', $booking->getKey())->where('account_type', LedgerAccount::Captain)
            ->where('type', LedgerEntryType::Earning)->firstOrFail();
        $status = in_array($earning->status, [LedgerEntryStatus::Pending, LedgerEntryStatus::OnHold], true) ? LedgerEntryStatus::Pending : LedgerEntryStatus::Available;

        return $this->write($earning->account, $booking, LedgerEntryType::Deduction, -$cents, $status,
            $status === LedgerEntryStatus::Pending ? ($earning->available_at ?? CarbonImmutable::now()) : null,
            "Complaint on trip {$booking->reference}: ".$note, 'complaint:'.$complaint->getKey().':captain-deduction',
            ['complaint' => $complaint->ulid], by: $admin, complaint: $complaint, account: LedgerAccount::Captain);
    }

    /** D31: the team paid a captain by bank transfer and recorded it (inside WithdrawalService, the captain locked). */
    public function recordCaptainPayment(Payout $payout, User $captain, User $admin): LedgerEntry
    {
        return $this->write($captain, null, LedgerEntryType::Payout, -$payout->amount_cents, LedgerEntryStatus::Paid, null,
            "Payment {$payout->reference}".($payout->manual_reference ? " ({$payout->manual_reference})" : ''), 'payout:'.$payout->getKey().':captain-payment',
            ['payout' => $payout->ulid], by: $admin, payout: $payout, account: LedgerAccount::Captain);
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
     * 7.3: pending money whose time has come becomes available (`ledger:release`, hourly). A trip's entries move
     * together, under the booking's row lock — the lock a new report takes too, so a report sent at the last minute
     * always wins. A trip waits (until a later run) while a report on it is open, a refund on it waits for the admin
     * or the provider, or a chargeback on it is open.
     *
     * @return int entries released
     */
    public function release(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $released = 0;
        $bookings = LedgerEntry::query()->where('status', LedgerEntryStatus::Pending)->where('available_at', '<=', $now)
            ->whereNotNull('booking_id')->distinct()->orderBy('booking_id')->pluck('booking_id');
        foreach ($bookings as $bookingId) {
            $released += DB::transaction(function () use ($bookingId, $now) {
                $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->first();

                return $booking === null ? 0 : $this->releaseTrip($booking, $now);
            });
        }

        // Money that belongs to no trip (e.g. an adjustment that waits, 7.5).
        return $released + LedgerEntry::query()->whereNull('booking_id')->where('status', LedgerEntryStatus::Pending)
            ->where('available_at', '<=', $now)->update(['status' => LedgerEntryStatus::Available->value, 'updated_at' => $now]);
    }

    /** Whether a trip's money must wait: an open report, a refund not finished, an open chargeback. */
    public function releaseBlocked(Booking $booking): bool
    {
        return BookingComplaint::query()->where('booking_id', $booking->getKey())->where('status', ComplaintStatus::Open)->exists()
            || Refund::query()->where('booking_id', $booking->getKey())->whereIn('status', [RefundStatus::Requested, RefundStatus::Pending])->exists()
            || Dispute::query()->where('booking_id', $booking->getKey())->whereNotIn('status', Dispute::CLOSED)->exists();
    }

    /**
     * 7.4: a report puts the trip's owner earnings on hold (inside ComplaintService's transaction, the booking
     * locked) — pending or already available; money already paid out stays paid (a deduction can still be taken).
     *
     * @return list<int> the entries put on hold
     */
    public function holdForComplaint(BookingComplaint $complaint): array
    {
        $entries = LedgerEntry::query()->where('booking_id', $complaint->booking_id)->where('account_type', LedgerAccount::Owner)
            ->whereIn('type', LedgerEntryType::tripTypes())->whereIn('status', [LedgerEntryStatus::Pending, LedgerEntryStatus::Available])
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($entries as $entry) {
            $entry->status = LedgerEntryStatus::OnHold;
            $entry->save();
        }

        return array_map(intval(...), $entries->modelKeys());
    }

    /**
     * 7.4: the report is decided — the entries it held go back to pending (their release time kept) and the trip is
     * released at once when nothing else holds it; otherwise a later `ledger:release` run does it.
     */
    public function releaseHold(BookingComplaint $complaint, Booking $booking, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        $held = array_map(intval(...), (array) ($complaint->held_entries ?? []));
        if ($held !== []) {
            LedgerEntry::query()->whereKey($held)->where('booking_id', $booking->getKey())->where('status', LedgerEntryStatus::OnHold)
                ->update(['status' => LedgerEntryStatus::Pending->value, 'updated_at' => $now]);
        }
        $this->releaseTrip($booking, $now);
    }

    /**
     * 7.4: what a deduction can take at most — the trip's owner earnings (after commission and refunds).
     */
    public function deductibleCents(Booking $booking): int
    {
        return max(0, (int) LedgerEntry::query()->where('booking_id', $booking->getKey())->where('account_type', LedgerAccount::Owner)
            ->whereIn('type', LedgerEntryType::tripTypes())->where('status', '!=', LedgerEntryStatus::Reversed)->sum('amount_cents'));
    }

    /**
     * 7.4: a deduction after a report (inside ComplaintService's transaction). It waits with the trip's earnings
     * (pending, the same release time) and is released with them; if they were paid out already, the owner's
     * available balance goes below zero and their next earnings pay it back.
     */
    public function deduct(BookingComplaint $complaint, Booking $booking, int $cents, User $admin, string $note): LedgerEntry
    {
        $earning = LedgerEntry::query()->where('booking_id', $booking->getKey())->where('account_type', LedgerAccount::Owner)
            ->where('type', LedgerEntryType::Earning)->firstOrFail();
        $availableAt = $earning->available_at ?? CarbonImmutable::now();

        return $this->write($earning->account, $booking, LedgerEntryType::Deduction, -$cents, LedgerEntryStatus::Pending, $availableAt,
            "Complaint on trip {$booking->reference}: ".$note, 'complaint:'.$complaint->getKey().':deduction', ['complaint' => $complaint->ulid], by: $admin, complaint: $complaint);
    }

    /**
     * The owner earnings each report holds now (for the owner's and the admin's complaint screens).
     *
     * @param  Collection<int, BookingComplaint>  $complaints
     * @return array<int, int> complaint id => cents on hold
     */
    public function heldFor(Collection $complaints): array
    {
        $ids = $complaints->flatMap(fn (BookingComplaint $complaint) => (array) ($complaint->held_entries ?? []))->map(intval(...))->unique()->values()->all();
        $held = $ids === [] ? collect() : LedgerEntry::query()->whereKey($ids)->where('status', LedgerEntryStatus::OnHold)->pluck('amount_cents', 'id');

        return $complaints->mapWithKeys(fn (BookingComplaint $complaint) => [$complaint->getKey() => (int) collect((array) ($complaint->held_entries ?? []))
            ->sum(fn ($id) => (int) ($held[(int) $id] ?? 0))])->all();
    }

    /** What the owner earned from trips that already ran, after commission, refunds and deductions (the dashboard). */
    public function earnedToDate(User $user, LedgerAccount $account = LedgerAccount::Owner, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        return (int) LedgerEntry::query()->of($user, $account)->where('status', '!=', LedgerEntryStatus::Reversed)
            ->where('type', '!=', LedgerEntryType::Payout)
            ->where(fn ($query) => $query->whereNull('booking_id')->orWhereHas('booking', fn ($trip) => $trip->where('ends_at', '<=', $now)))
            ->sum('amount_cents');
    }

    /**
     * An owner's balances (PLAN §7.6): pending, available to withdraw (it can go below zero after a deduction, and
     * future earnings pay it back; a withdrawal being sent is already taken off), on hold, paid out, withdrawals in
     * progress, and the next time pending money is released.
     *
     * @return array{pending: int, available: int, on_hold: int, paid: int, in_progress: int, next_release: ?CarbonImmutable}
     */
    public function balances(User $user, LedgerAccount $account = LedgerAccount::Owner): array
    {
        $next = LedgerEntry::query()->of($user, $account)->where('status', LedgerEntryStatus::Pending)->where('amount_cents', '>', 0)
            ->whereNotNull('available_at')->orderBy('available_at')->value('available_at');

        return ($this->balancesFor([$user->getKey()], $account)[$user->getKey()] ?? self::EMPTY_BALANCES)
            + ['next_release' => $next === null ? null : CarbonImmutable::parse($next)];
    }

    /**
     * Several accounts' balances at once (the admin's owner list).
     *
     * @param  list<int>  $accountIds
     * @return array<int, array{pending: int, available: int, on_hold: int, paid: int, in_progress: int}>
     */
    public function balancesFor(array $accountIds, LedgerAccount $account = LedgerAccount::Owner): array
    {
        if ($accountIds === []) {
            return [];
        }
        $rows = LedgerEntry::query()->where('account_type', $account)->whereIn('account_id', $accountIds)
            ->where('status', '!=', LedgerEntryStatus::Reversed)
            ->selectRaw('account_id, status, type, SUM(amount_cents) as total')->groupBy('account_id', 'status', 'type')->get();

        return collect($accountIds)->mapWithKeys(fn ($id) => [(int) $id => $this->sums($rows->where('account_id', $id))])->all();
    }

    /**
     * What the platform still owes all owners (D27, Admin → Finance): money not yet paid out — pending, on hold,
     * available and withdrawals being sent. An owner below zero (a deduction after their money was paid out) owes
     * us instead: that doesn't lower what the others are owed.
     *
     * @return array{pending: int, on_hold: int, available: int, in_progress: int, total: int, owed_to_us: int, accounts: int}
     */
    public function owedToAccounts(): array
    {
        $rows = LedgerEntry::query()->where('status', '!=', LedgerEntryStatus::Reversed)
            ->selectRaw('account_type, account_id, status, type, SUM(amount_cents) as total')->groupBy('account_type', 'account_id', 'status', 'type')->get();
        $owed = ['pending' => 0, 'on_hold' => 0, 'available' => 0, 'in_progress' => 0, 'total' => 0, 'owed_to_us' => 0, 'accounts' => 0];
        foreach ($rows->groupBy(fn ($row) => $row->account_type->value.':'.$row->account_id) as $group) {
            $sums = $this->sums($group);
            $unpaid = $sums['pending'] + $sums['on_hold'] + $sums['available'] + $sums['in_progress'];
            $owed['pending'] += $sums['pending'];
            $owed['on_hold'] += $sums['on_hold'];
            $owed['available'] += max(0, $sums['available']);
            $owed['in_progress'] += $sums['in_progress'];
            $owed['total'] += max(0, $unpaid);
            $owed['owed_to_us'] += max(0, -$unpaid);
            $owed['accounts'] += $unpaid > 0 ? 1 : 0;
        }

        return $owed;
    }

    /**
     * 7.5: a withdrawal reserves its amount (inside WithdrawalService's transaction, the owner's profile locked).
     * Counted as available (−), so the balance can't be asked for twice.
     */
    public function reserveWithdrawal(Payout $payout, User $owner): LedgerEntry
    {
        return $this->write($owner, null, LedgerEntryType::Payout, -$payout->amount_cents, LedgerEntryStatus::Available, null,
            "Withdrawal {$payout->reference}".($payout->destination ? " to {$payout->destination}" : ''), 'payout:'.$payout->getKey().':withdrawal',
            ['payout' => $payout->ulid], by: $owner, payout: $payout);
    }

    /** 7.5: the withdrawal was sent — its entry counts as paid out. */
    public function settleWithdrawal(Payout $payout): void
    {
        LedgerEntry::query()->where('payout_id', $payout->getKey())->where('type', LedgerEntryType::Payout)
            ->where('status', LedgerEntryStatus::Available)->update(['status' => LedgerEntryStatus::Paid->value, 'updated_at' => now()]);
    }

    /** 7.5: the withdrawal was rejected — its amount is available again. */
    public function reverseWithdrawal(Payout $payout): void
    {
        LedgerEntry::query()->where('payout_id', $payout->getKey())->where('type', LedgerEntryType::Payout)
            ->where('status', LedgerEntryStatus::Available)->update(['status' => LedgerEntryStatus::Reversed->value, 'updated_at' => now()]);
    }

    /**
     * 7.5: the team's correction (+ or −), available at once. `$key` is the admin form's idempotency key: the same
     * form sent twice writes one entry.
     */
    public function adjust(User $owner, int $cents, string $description, User $admin, string $key, LedgerAccount $account = LedgerAccount::Owner): LedgerEntry
    {
        $key = 'adjustment:'.$key;

        return LedgerEntry::query()->where('idempotency_key', $key)->first()
            ?? $this->write($owner, null, LedgerEntryType::Adjustment, $cents, LedgerEntryStatus::Available, null, $description, $key, [], by: $admin, account: $account);
    }

    /**
     * @param  Collection<int, mixed>  $rows  grouped sums (status, type, total) of one account
     * @return array{pending: int, available: int, on_hold: int, paid: int, in_progress: int}
     */
    private function sums(Collection $rows): array
    {
        $sum = fn (array $statuses, ?LedgerEntryType $type = null) => (int) $rows
            ->filter(fn ($row) => in_array($row->status, $statuses, true) && ($type === null || $row->type === $type))->sum('total');

        return [
            'pending' => $sum([LedgerEntryStatus::Pending]),
            'available' => $sum(LedgerEntryStatus::settled()),
            'on_hold' => $sum([LedgerEntryStatus::OnHold]),
            'paid' => -$sum([LedgerEntryStatus::Paid], LedgerEntryType::Payout),
            'in_progress' => -$sum([LedgerEntryStatus::Available], LedgerEntryType::Payout),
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
            $tip = (int) $group->where('type', LedgerEntryType::Gratuity)->sum('amount_cents');
            $net = (int) $group->sum('amount_cents');
            $status = $earning->status;
            $fullyRefunded = $refunded > 0 && $net <= 0;
            $detail = array_filter([
                $booking->boat?->title,
                $booking->hours.' hrs',
                $commission > 0 ? money($gross, 'never').' gross − '.money($commission, 'never').' commission'
                    : ($tip > 0 ? money($gross - $tip, 'always').' pay + '.money($tip, 'always').' gratuity' : null),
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

        $rows = $rows->concat($others->map(function (LedgerEntry $entry) use ($tz, $account) {
            $sending = $entry->type === LedgerEntryType::Payout && $entry->status === LedgerEntryStatus::Available; // reserved, not sent yet

            return new Fluent([
                'date' => $entry->created_at->setTimezone($tz),
                'kind' => $entry->type->value,
                'title' => $entry->type === LedgerEntryType::Payout && $account === LedgerAccount::Captain ? 'Payment' : $entry->type->label(),
                'detail' => $entry->description,
                'ref' => $entry->booking?->reference ?? '',
                'amount_cents' => $entry->amount_cents,
                'status' => $sending ? 'in_progress' : $entry->status->value,
                'status_label' => $sending ? 'In progress' : $entry->status->label(),
                'status_class' => $sending ? 'bg-amber-100 text-amber-800' : $entry->status->badge(),
                'available_at' => $entry->status === LedgerEntryStatus::Pending ? $entry->available_at?->setTimezone($tz) : null,
            ]);
        }));

        return $rows->sortByDesc(fn (Fluent $row) => $row->date->getTimestamp())->values();
    }

    /** One trip's pending money whose time has come → available, unless something holds it (the booking is locked). */
    private function releaseTrip(Booking $booking, CarbonImmutable $now): int
    {
        if ($this->releaseBlocked($booking)) {
            return 0;
        }

        return LedgerEntry::query()->where('booking_id', $booking->getKey())->where('status', LedgerEntryStatus::Pending)
            ->where('available_at', '<=', $now)->update(['status' => LedgerEntryStatus::Available->value, 'updated_at' => $now]);
    }

    private function key(Booking $booking, string $part): string
    {
        return 'booking:'.$booking->getKey().':'.$part;
    }

    /** @param  array<string, mixed>  $meta */
    private function write(User $holder, ?Booking $booking, LedgerEntryType $type, int $cents, LedgerEntryStatus $status, ?CarbonImmutable $availableAt, string $description, string $key, array $meta, ?Refund $refund = null, ?User $by = null, ?BookingComplaint $complaint = null, ?Payout $payout = null, LedgerAccount $account = LedgerAccount::Owner): LedgerEntry
    {
        return tap((new LedgerEntry)->forceFill([
            'account_type' => $account,
            'account_id' => $holder->getKey(),
            'booking_id' => $booking?->getKey(),
            'refund_id' => $refund?->getKey(),
            'complaint_id' => $complaint?->getKey(),
            'payout_id' => $payout?->getKey(),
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
