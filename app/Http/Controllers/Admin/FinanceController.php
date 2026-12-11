<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Demo\DemoAdmin;
use Illuminate\View\View;

/**
 * Withdrawals (approve / reject / hold, pause owner payouts) — demo until 7.5. Payments, refunds and disputes are
 * real since 5.5 (PaymentController), complaints since 7.4 (ComplaintController).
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
}
