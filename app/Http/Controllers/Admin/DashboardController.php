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
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/**
 * Admin home (PLAN §12). Real data: the fleet and catalog numbers and the recent activity (3.4.7); since 7.6 the
 * trips, money, the "Needs attention" list, the next trips and the withdrawals waiting. Only the inbox count is
 * still demo data (Phase 9).
 */
class DashboardController extends Controller
{
    public function __invoke(AdminSummary $summary): View
    {
        return view('admin.dashboard', [
            'stats' => $summary->stats(),
            'actions' => $summary->actions(),
            'fleet' => [
                'live' => Boat::query()->where('status', BoatStatus::Published)->count(),
                'unavailable' => Boat::query()->where('status', BoatStatus::Published)->where('booking_enabled', false)->count(),
                'hidden' => Boat::query()->whereNotIn('status', [BoatStatus::Published, BoatStatus::PendingReview, BoatStatus::ChangesRequested])->count(),
                'review' => Boat::query()->whereIn('status', [BoatStatus::PendingReview, BoatStatus::ChangesRequested])->count(),
                'experiences' => Experience::query()->where('is_active', true)->count(),
                'captains' => Captain::query()->where('is_active', true)->count(),
                'licenses' => Captain::query()->where('is_active', true)->whereNotNull('license_expires_on')->whereDate('license_expires_on', '<=', today()->addDays(30))->count(),
            ],
            'upcoming' => Booking::query()->where('status', BookingStatus::Confirmed)->where('starts_at', '>=', now())
                ->with(['boat:id,title', 'experience:id,name', 'captain:id,name'])->orderBy('starts_at')->orderBy('id')->limit(6)->get(),
            'activity' => AuditLog::query()->with('actor')->latest('id')->limit(6)->get(),
            'withdrawals' => Payout::query()->whereIn('status', PayoutStatus::open())->with('payee')->orderBy('requested_at')->orderBy('id')->limit(5)->get(),
            'now' => CarbonImmutable::now(config('app.display_timezone')),
        ]);
    }
}
