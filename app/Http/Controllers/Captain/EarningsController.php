<?php

namespace App\Http\Controllers\Captain;

use App\Enums\LedgerAccount;
use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Services\LedgerService;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Earnings (`/captain/earnings`, PLAN 8.4, D31): the captain's own ledger only — pay and gratuity per trip, deductions,
 * adjustments and the payments our team sent — with what is pending, owed now and paid so far.
 */
class EarningsController extends Controller
{
    public function __invoke(Request $request, LedgerService $ledger, SettingsService $settings): View
    {
        $user = $request->user();

        return view('captain.earnings', [
            'captain' => $request->attributes->get('captain'),
            'balances' => $ledger->balances($user, LedgerAccount::Captain),
            'statement' => $ledger->statement($user, LedgerAccount::Captain),
            'payments' => Payout::query()->of($user, LedgerAccount::Captain)->latest('paid_at')->latest('id')->limit(50)->get(),
            'delayHours' => (int) $settings->get('payout_delay_hours', 72),
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }
}
