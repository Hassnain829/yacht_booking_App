<?php

/*
|--------------------------------------------------------------------------
| Owner money defaults (Phase 1 leftover)
|--------------------------------------------------------------------------
|
| Since 7.6 the owner screens read the database (the ledger, withdrawals, complaints). Only CatalogSeeder reads this
| file: the first values of the owner money settings (Settings → commission, payout delay, complaint window, minimum
| withdrawal — PLAN §6.7, R3, R4, R7). Change them in Admin → Settings, not here.
|
*/

return [

    // Settings that move to the `settings` table (PLAN §6.7, R3, R4, R7).
    'money' => [
        'commission_bp' => 2000,
        'payout_delay_hours' => 72,
        'complaint_window_hours' => 72,
        'min_withdrawal_cents' => 5000,
    ],

];
