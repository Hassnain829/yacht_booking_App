<?php

namespace App\Support\Owner;

use App\Enums\BoatOwnership;
use App\Enums\BookingItemType;
use App\Enums\BookingStatus;
use App\Enums\LedgerAccount;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\Payee;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\User;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;

/**
 * The trips on an owner's boats (PLAN 6.6), in the shape the owner screens use (mockup owner-dashboard / bookings /
 * calendar): paid trips only, the guest as "First L." — never their phone or email (D24) — and what the owner earns:
 * the lines paid to them (charter, fuel & cleaning, their add-ons, their captain) less our commission on the charter.
 * Since 7.2 a trip's earnings and their status come from the ledger (LedgerService, the commission fixed at booking
 * time); a trip without ledger entries (none written yet) shows the same sum worked out from its lines.
 */
final class OwnerTrips
{
    public const RELEASE_HOURS = 72;

    public const BOOKING_STATUSES = [
        'confirmed' => ['label' => 'Confirmed', 'class' => 'bg-emerald-100 text-emerald-800'],
        'completed' => ['label' => 'Completed', 'class' => 'bg-navy-100 text-navy-700'],
        'cancelled' => ['label' => 'Cancelled', 'class' => 'bg-red-100 text-red-700'],
    ];

    public const EARNING_STATUSES = [
        'pending' => ['label' => 'Pending', 'class' => 'bg-navy-100 text-navy-700'],
        'available' => ['label' => 'Available', 'class' => 'bg-emerald-100 text-emerald-800'],
        'on_hold' => ['label' => 'On hold', 'class' => 'bg-amber-100 text-amber-800'],
        'refunded' => ['label' => 'Refunded', 'class' => 'bg-red-100 text-red-700'],
    ];

    public function __construct(private SettingsService $settings) {}

    public function commissionBp(User $owner): int
    {
        return $owner->ownerProfile?->commission_bp ?? (int) $this->settings->get('commission_bp', 2000);
    }

    /** @return Collection<int, Fluent> oldest first */
    public function for(User $owner, ?int $boatId = null): Collection
    {
        $commission = $this->commissionBp($owner);
        $now = CarbonImmutable::now();

        return Booking::query()
            ->whereHas('boat', fn ($query) => $query->where('owner_id', $owner->getKey())->where('ownership', BoatOwnership::Owner))
            ->when($boatId !== null, fn ($query) => $query->where('boat_id', $boatId))
            ->where(fn ($query) => $query->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::NoShow])
                ->orWhere(fn ($q) => $q->where('status', BookingStatus::Cancelled)->where('amount_paid_cents', '>', 0)))
            ->with(['boat', 'experience', 'captain', 'items', 'ledgerEntries' => fn ($query) => $query->where('account_type', LedgerAccount::Owner)
                ->where('account_id', $owner->getKey())->whereIn('type', LedgerEntryType::tripTypes())->where('status', '!=', LedgerEntryStatus::Reversed)])
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Booking $booking) => $this->trip($booking, $commission, $now));
    }

    private function trip(Booking $booking, int $commissionBp, CarbonImmutable $now): Fluent
    {
        $tz = config('app.display_timezone');
        $start = CarbonImmutable::parse($booking->starts_at)->setTimezone($tz);
        $end = CarbonImmutable::parse($booking->ends_at)->setTimezone($tz);
        $cancelled = $booking->status === BookingStatus::Cancelled;
        $status = $cancelled ? 'cancelled' : ($end->lte($now) || $booking->status !== BookingStatus::Confirmed ? 'completed' : 'confirmed');

        $owners = $booking->items->filter(fn (BookingItem $item) => $item->payee === Payee::Owner && $item->booking_extension_id === null);
        $charter = (int) $owners->where('type', BookingItemType::Charter)->sum('amount_cents');
        $entries = $booking->relationLoaded('ledgerEntries') ? $booking->ledgerEntries : collect();
        $earned = $entries->firstWhere('type', LedgerEntryType::Earning);
        if ($earned !== null) {
            $gross = (int) $entries->whereIn('type', [LedgerEntryType::Earning, LedgerEntryType::Gratuity])->sum('amount_cents');
            $commission = -(int) $entries->where('type', LedgerEntryType::Commission)->sum('amount_cents');
            $net = (int) $entries->sum('amount_cents');
            $refunded = $entries->contains('type', LedgerEntryType::RefundReversal) && $net <= 0;
            $availableAt = $earned->available_at?->setTimezone($tz) ?? $end->addHours(self::RELEASE_HOURS);
            $earning = $refunded ? 'refunded' : match ($earned->status) {
                LedgerEntryStatus::Pending => 'pending',
                LedgerEntryStatus::OnHold => 'on_hold',
                default => 'available',
            };
            $counts = ! $refunded;
        } else {
            $gross = (int) $owners->sum('amount_cents');
            $commission = (int) round($charter * $commissionBp / 10000);
            $net = $gross - $commission;
            $availableAt = $end->addHours(self::RELEASE_HOURS);
            $earning = match (true) {
                $cancelled => 'refunded',
                $now->lt($availableAt) => 'pending',
                default => 'available',
            };
            $counts = ! $cancelled;
        }

        return new Fluent([
            'ulid' => $booking->ulid,
            'ref' => $booking->reference,
            'boat' => new Fluent(['ulid' => $booking->boat->ulid, 'short_title' => $booking->boat->title]),
            'experience' => $booking->experience?->name ?? 'Private charter',
            'starts_at' => $start,
            'ends_at' => $end,
            'hours' => $booking->hours,
            'guests' => $booking->guests,
            'occasion' => $booking->occasion,
            'customer' => trim(($booking->contact_first_name ?? 'Guest').' '.mb_substr((string) $booking->contact_last_name, 0, 1).($booking->contact_last_name ? '.' : '')),
            'captain' => $booking->captain?->name,
            'status' => $status,
            'status_label' => self::BOOKING_STATUSES[$status]['label'],
            'status_class' => self::BOOKING_STATUSES[$status]['class'],
            'cancelled_by' => $booking->cancelled_by_role,
            'is_upcoming' => ! $cancelled && $start->gt($now),
            'charter_cents' => $counts ? $charter : 0,
            'gross_cents' => $counts ? $gross : 0,
            'commission_cents' => $counts ? $commission : 0,
            'net_cents' => $counts ? $net : 0,
            'available_at' => $availableAt,
            'earning_status' => $earning,
            'earning_label' => self::EARNING_STATUSES[$earning]['label'],
            'earning_class' => self::EARNING_STATUSES[$earning]['class'],
        ]);
    }
}
