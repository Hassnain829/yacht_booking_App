<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LedgerAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustCaptainPayRequest;
use App\Http\Requests\Admin\PayCaptainRequest;
use App\Models\Captain;
use App\Models\Payout;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\WithdrawalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin → Captains → a captain → Pay (PLAN 8.4, D31): what we owe the captain (pending, owed now, paid), their
 * statement (the same rows the captain sees) and the payments the team recorded. The team pays by bank transfer
 * outside the site and records it here, or adjusts the balance — sensitive actions (a reason + the password,
 * audit-logged, the captain emailed). Money only moves through WithdrawalService.
 */
class CaptainPayController extends Controller
{
    public function show(Captain $captain, LedgerService $ledger): View
    {
        Gate::authorize('approve-payouts');
        $user = $captain->user_id === null ? null : User::withTrashed()->find($captain->user_id);

        return view('admin.captains.pay', [
            'captain' => $captain,
            'account' => $user,
            'balances' => $user === null ? null : $ledger->balances($user, LedgerAccount::Captain),
            'statement' => $user === null ? collect() : $ledger->statement($user, LedgerAccount::Captain),
            'payments' => $user === null ? collect() : Payout::query()->of($user, LedgerAccount::Captain)->with('reviewer')->latest('paid_at')->latest('id')->limit(50)->get(),
        ]);
    }

    public function pay(PayCaptainRequest $request, Captain $captain, WithdrawalService $withdrawals): RedirectResponse
    {
        $payout = $withdrawals->payCaptain($captain, $request->amountCents(), $request->bankReference(), $request->user(), $request->reason(), $request->formKey());

        return redirect()->route('admin.captains.pay', $captain)->with('status', "Payment {$payout->reference} recorded. {$captain->name} was emailed.");
    }

    public function adjust(AdjustCaptainPayRequest $request, Captain $captain, WithdrawalService $withdrawals): RedirectResponse
    {
        $withdrawals->adjustCaptain($captain, $request->amountCents(), $request->description(), $request->user(), $request->reason(), $request->formKey());

        return redirect()->route('admin.captains.pay', $captain)->with('status', "The adjustment was added to {$captain->name}'s balance. The captain was emailed.");
    }
}
