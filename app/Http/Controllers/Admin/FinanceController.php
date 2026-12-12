<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlatformPayoutRequest;
use App\Http\Requests\Admin\SensitiveActionRequest;
use App\Models\PlatformPayout;
use App\Services\PlatformFinance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin → Finance (PLAN 7.6, D27): the platform's Stripe balance next to what is owed to owners, what is the
 * platform's to pay out now, this month's money, and "Pay out my share" to the business bank set in the Stripe
 * Dashboard (two-factor login + the password + a reason, audit-logged). Withdrawals are on Admin → Payouts (7.5),
 * card payments on Admin → Payments (5.5).
 */
class FinanceController extends Controller
{
    public function index(Request $request, PlatformFinance $finance): View
    {
        Gate::authorize('approve-payouts');

        return view('admin.finance.overview', [
            'position' => $finance->position(),
            'month' => $finance->month(),
            'payouts' => PlatformPayout::query()->with('requester')->latest('id')->limit(20)->get(),
            'twoFactor' => $request->user()->hasEnabledTwoFactorAuthentication(),
            'needsPassword' => SensitiveActionRequest::needsPassword(),
        ]);
    }

    /** "Pay out my share". */
    public function payout(PlatformPayoutRequest $request, PlatformFinance $finance): RedirectResponse
    {
        $payout = $finance->payOut($request->user(), $request->amountCents(), $request->reason());

        return redirect()->route('admin.finance.index')->withFragment('platform-payouts')
            ->with('status', money($payout->amount_cents, 'always').' is on its way to your business bank.');
    }
}
