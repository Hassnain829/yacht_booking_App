<?php

namespace App\Console\Commands;

use App\Services\CaptainAccountService;
use Illuminate\Console\Command;

/**
 * The nightly license check (PLAN §7.8, 8.1): captains are told 30 days before their license ends and when it ended
 * (once per expiry date); the team is told when it ended. An expired license already stops new trips (eligibility).
 */
class CheckCaptainLicenses extends Command
{
    protected $signature = 'captains:check-licenses';

    protected $description = 'Email captains whose license expires within 30 days or expired, and alert the team';

    public function handle(CaptainAccountService $accounts): int
    {
        $this->info('Sent '.$accounts->checkLicenses().' license notices.');

        return self::SUCCESS;
    }
}
