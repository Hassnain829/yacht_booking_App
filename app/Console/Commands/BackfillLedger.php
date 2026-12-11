<?php

namespace App\Console\Commands;

use App\Enums\BoatOwnership;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\Refund;
use App\Services\LedgerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Writes the ledger for trips paid before it existed (PLAN 7.2): every confirmed trip on an owner's boat, then the
 * refunds that succeeded on them, oldest first — exactly what the live hooks would have written. Run once after
 * migrating; running it again writes nothing new (every entry has its unique key). The commission is the owner's
 * rate today (older trips kept no copy of it).
 */
class BackfillLedger extends Command
{
    protected $signature = 'ledger:backfill';

    protected $description = 'Write the owners\' ledger entries for trips and refunds made before the ledger existed';

    public function handle(LedgerService $ledger): int
    {
        $before = DB::table('ledger_entries')->count();
        $trips = 0;
        Booking::query()->whereNotNull('confirmed_at')->where('amount_paid_cents', '>', 0)
            ->whereHas('boat', fn ($query) => $query->withTrashed()->where('ownership', BoatOwnership::Owner))
            ->orderBy('id')->each(function (Booking $booking) use ($ledger, &$trips) {
                DB::transaction(function () use ($booking, $ledger) {
                    $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
                    $ledger->recordBooking($locked);
                });
                $trips++;
            });

        Refund::query()->where('status', RefundStatus::Succeeded)->orderBy('refunded_at')->orderBy('id')
            ->each(function (Refund $refund) use ($ledger) {
                DB::transaction(function () use ($refund, $ledger) {
                    $booking = Booking::query()->whereKey($refund->booking_id)->lockForUpdate()->first();
                    if ($booking !== null) {
                        $ledger->recordRefund($refund, $booking);
                    }
                });
            });

        $this->info("Checked {$trips} owner trips; wrote ".(DB::table('ledger_entries')->count() - $before).' ledger entries.');

        return self::SUCCESS;
    }
}
