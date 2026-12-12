<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Services\LedgerService;
use App\Services\SettingsService;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Fluent;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Earnings statement (PLAN §7.6, 7.2): the owner's ledger — balances and one row per trip — and its CSV export (7.6).
 * Only the signed-in owner's own entries, never a guest's contact details.
 */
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

    /** The statement as a CSV file (the owner's bookkeeping). */
    public function export(Request $request, LedgerService $ledger): StreamedResponse
    {
        return Csv::download('earnings-'.now(config('app.display_timezone'))->format('Y-m-d').'.csv',
            ['Date (Chicago)', 'Type', 'Trip', 'Description', 'Status', 'Amount (USD)', 'Available on'],
            $ledger->statement($request->user())->map(fn (Fluent $row) => [
                $row->date->format('Y-m-d'),
                $row->title,
                $row->ref,
                $row->detail,
                $row->status_label,
                Csv::usd($row->amount_cents),
                $row->available_at?->format('Y-m-d') ?? '',
            ]));
    }
}
