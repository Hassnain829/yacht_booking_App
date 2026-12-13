<?php

namespace App\Console\Commands;

use App\Services\CaptainOfferService;
use Illuminate\Console\Command;

/**
 * Trip offers past their deadline become expired (PLAN §7.8, 8.2), every minute. A trip left with no captain and no
 * open offer alerts the team. Running it twice changes nothing.
 */
class ExpireCaptainOffers extends Command
{
    protected $signature = 'captains:expire-offers';

    protected $description = 'Expire trip offers whose deadline passed and alert the team about trips still without a captain';

    public function handle(CaptainOfferService $offers): int
    {
        $this->info('Expired '.$offers->expireOffers().' trip offers.');

        return self::SUCCESS;
    }
}
