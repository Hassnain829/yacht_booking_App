<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BoatStatus;
use App\Enums\BookingStatus;
use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\Captain;
use App\Models\Experience;
use App\Models\Payout;
use App\Support\Admin\AdminSummary;
use App\Support\Admin\DashboardTrend;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/**
 * Admin home (PLAN §12; redesigned in 10.B.1). Everything is real data: the trips and money (AdminSummary), the
 * "Needs attention" to-do list (AdminSummary::actions — the same list feeds the sidebar counts, so its shape stays),
 * the last 30 days (DashboardTrend), the next 7 days' trips, the fleet and catalog numbers, the withdrawals waiting
 * and the recent activity.
 */
class DashboardController extends Controller
{
    /** How many trips the 7-day agenda lists at most (the rest are one click away in Bookings). */
    private const AGENDA_LIMIT = 30;

    public function __invoke(AdminSummary $summary, DashboardTrend $trend): View
    {
        $now = CarbonImmutable::now(config('app.display_timezone'));

        return view('admin.dashboard', [
            'stats' => $summary->stats(),
            'actions' => $summary->actions(),
            'trend' => $trend->build($now),
            'fleet' => [
                'live' => Boat::query()->where('status', BoatStatus::Published)->count(),
                'unavailable' => Boat::query()->where('status', BoatStatus::Published)->where('booking_enabled', false)->count(),
                'hidden' => Boat::query()->whereNotIn('status', [BoatStatus::Published, BoatStatus::PendingReview, BoatStatus::ChangesRequested])->count(),
                'review' => Boat::query()->whereIn('status', [BoatStatus::PendingReview, BoatStatus::ChangesRequested])->count(),
                'experiences' => Experience::query()->where('is_active', true)->count(),
                'captains' => Captain::query()->where('is_active', true)->count(),
                'licenses' => Captain::query()->where('is_active', true)->whereNotNull('license_expires_on')->whereDate('license_expires_on', '<=', today()->addDays(30))->count(),
            ],
            // Today (Chicago) and the 6 days after it: confirmed trips, a trip under way today included.
            'agenda' => Booking::query()->where('status', BookingStatus::Confirmed)
                ->whereBetween('starts_at', [$now->startOfDay()->utc(), $now->startOfDay()->addDays(6)->endOfDay()->utc()])
                ->with(['boat:id,title', 'experience:id,name', 'captain:id,name'])->orderBy('starts_at')->orderBy('id')->limit(self::AGENDA_LIMIT)->get(),
            'activity' => AuditLog::query()->with('actor')->latest('id')->limit(6)->get(),
            'withdrawals' => Payout::query()->whereIn('status', PayoutStatus::open())->with('payee')->orderBy('requested_at')->orderBy('id')->limit(5)->get(),
            'now' => $now,
        ]);
    }
}
