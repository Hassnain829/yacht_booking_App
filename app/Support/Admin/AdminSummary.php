<?php

namespace App\Support\Admin;

use App\Enums\BoatStatus;
use App\Enums\BookingStatus;
use App\Enums\CaptainApplicationStatus;
use App\Enums\ComplaintStatus;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\PaymentIntentStatus;
use App\Enums\PayoutStatus;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\BookingComplaint;
use App\Models\Captain;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Refund;
use App\Support\Demo\DemoAdmin;
use Carbon\CarbonImmutable;

/**
 * The admin's numbers (PLAN §12, real since 7.6): the "Needs attention" list (also the sidebar counts) and the
 * dashboard's trips and money. Only the inbox count is still demo data until the inbox is built (Phase 9).
 */
final class AdminSummary
{
    public function __construct(private DemoAdmin $demo) {}

    /**
     * @return list<array{0: string, 1: string, 2: int, 3: string}> [icon, label, count, url]
     */
    public function actions(): array
    {
        return [
            ['clipboard-check', 'Listings to review', Boat::query()->where('status', BoatStatus::PendingReview)->count(), route('admin.listings.index')],
            ['landmark', 'Withdrawals to approve', Payout::query()->whereIn('status', [PayoutStatus::Requested, PayoutStatus::Failed])->count(), route('admin.payouts.index')],
            ['message-square-warning', 'Open complaints', BookingComplaint::query()->where('status', ComplaintStatus::Open)->count(), route('admin.complaints.index')],
            ['ship-wheel', 'Trips without a captain', Booking::query()->needsCaptain()->count(), route('admin.bookings.index', ['captain' => 'none', 'when' => 'upcoming'])],
            ['timer-off', 'Offers expired, no captain', Booking::query()->captainOffersExpired()->count(), route('admin.bookings.index', ['captain' => 'expired', 'when' => 'upcoming'])],
            ['bell-ring', 'Trips not acknowledged', Booking::query()->captainNotAcknowledged()->count(), route('admin.bookings.index', ['captain' => 'unacknowledged', 'when' => 'upcoming'])],
            ['id-card', 'Captain applications', Captain::query()->where('application_status', CaptainApplicationStatus::Pending)->whereNotNull('user_id')->count(), route('admin.captains.index', ['status' => 'applications'])],
            ['file-badge', 'License changes to review', Captain::query()->whereNotNull('license_changes_at')->count(), route('admin.captains.index')],
            ['undo-2', 'Refunds to approve', Refund::query()->awaitingApproval()->count(), route('admin.payments.index', ['tab' => 'refunds'])],
            ['mail', 'New messages', $this->demo->messages()->where('status', 'new')->count(), route('admin.inbox.index')], // demo until Phase 9
        ];
    }

    /**
     * Trips today / in the next 7 days (Chicago), this month's card payments and commission, bookings by status.
     *
     * @return array{today: int, next7: int, month_gross: int, month_commission: int, by_status: array{confirmed: int, completed: int, cancelled: int}}
     */
    public function stats(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(config('app.display_timezone'));
        $today = [$now->startOfDay()->utc(), $now->endOfDay()->utc()];
        $month = [$now->startOfMonth()->utc(), $now->startOfMonth()->addMonth()->utc()];
        $counts = Booking::query()->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::Cancelled])
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'today' => Booking::query()->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])->whereBetween('starts_at', $today)->count(),
            'next7' => Booking::query()->where('status', BookingStatus::Confirmed)->where('starts_at', '>', $today[1])->where('starts_at', '<=', $now->addDays(7)->utc())->count(),
            'month_gross' => (int) Payment::query()->where('status', PaymentIntentStatus::Succeeded)->whereBetween('paid_at', $month)->sum('amount_cents'),
            'month_commission' => -(int) LedgerEntry::query()->where('type', LedgerEntryType::Commission)->where('status', '!=', LedgerEntryStatus::Reversed)->whereBetween('created_at', $month)->sum('amount_cents'),
            'by_status' => [
                'confirmed' => (int) ($counts[BookingStatus::Confirmed->value] ?? 0),
                'completed' => (int) ($counts[BookingStatus::Completed->value] ?? 0),
                'cancelled' => (int) ($counts[BookingStatus::Cancelled->value] ?? 0),
            ],
        ];
    }
}
