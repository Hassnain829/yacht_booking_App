<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Services\LedgerService;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Earnings statement (PLAN §7.6, 7.2): the owner's ledger — balances and one row per trip. CSV export comes with 7.6. */
class EarningsController extends Controller
{
    public function index(Request $request, LedgerService $ledger, SettingsService $settings): View
    {
        $owner = $request->user();

        return view('owner.earnings', [
            'balances' => $ledger->balances($owner),
            'ledger' => $ledger->statement($owner),
            'money' => [
                'commission_bp' => $owner->ownerProfile?->commission_bp ?? (int) $settings->get('commission_bp', 2000),
                'payout_delay_hours' => (int) $settings->get('payout_delay_hours', 72),
                'min_withdrawal_cents' => (int) $settings->get('min_withdrawal_cents', 5000),
            ],
        ]);
    }
}
