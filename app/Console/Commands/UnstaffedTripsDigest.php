<?php

namespace App\Console\Commands;

use App\Services\TripReminderService;
use Illuminate\Console\Command;

/** The team's morning list of trips in the next 7 days still without a captain (PLAN §11, 8.3). 8 AM Chicago. */
class UnstaffedTripsDigest extends Command
{
    protected $signature = 'captains:unstaffed-digest';

    protected $description = 'Email the team the trips in the next 7 days that still need a captain';

    public function handle(TripReminderService $reminders): int
    {
        $this->info('Listed '.$reminders->unstaffedDigest().' trips without a captain.');

        return self::SUCCESS;
    }
}
