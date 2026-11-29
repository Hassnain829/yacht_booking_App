<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Demo\DemoAdmin;
use Illuminate\View\View;

/**
 * Withdrawals (approve / reject / hold, pause owner payouts) and complaints — demo until Phase 7. Payments, refunds
 * and disputes are real since 5.5 (PaymentController).
 * Phase 7: PayoutService / ComplaintService; every action needs password.confirm + reason + audit entry.
 */
class FinanceController extends Controller
{
    public function payouts(DemoAdmin $admin): View
    {
        return view('admin.finance.payouts', [
            'withdrawals' => $admin->withdrawals(),
            'money' => config('demo_owner.money'),
        ]);
    }

    public function complaints(DemoAdmin $admin): View
    {
        return view('admin.finance.complaints', [
            'complaints' => $admin->complaints(),
            'money' => config('demo_owner.money'),
        ]);
    }
}
