<?php

namespace App\Console\Commands;

use App\Services\LedgerService;
use Illuminate\Console\Command;

/**
 * The owners' 72-hour release (PLAN §7.6, 7.3), hourly: pending earnings whose time has come become available to
 * withdraw — a trip at a time, and not while a report on it is open, a refund on it is waiting or a chargeback on it
 * is open (those wait for a later run). Running it twice changes nothing.
 */
class ReleaseEarnings extends Command
{
    protected $signature = 'ledger:release';

    protected $description = 'Make owner earnings available once their release time has passed';

    public function handle(LedgerService $ledger): int
    {
        $this->info('Released '.$ledger->release().' ledger entries.');

        return self::SUCCESS;
    }
}
