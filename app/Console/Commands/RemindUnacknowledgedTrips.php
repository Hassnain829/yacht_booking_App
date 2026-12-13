<?php

namespace App\Console\Commands;

use App\Services\CaptainOfferService;
use Illuminate\Console\Command;

/**
 * Trips the team gave a captain directly and the captain hasn't acknowledged after Settings → acknowledge reminder
 * hours (PLAN §7.8, 8.2): one reminder to the captain and an alert to the team. Every fifteen minutes; once per trip.
 */
class RemindUnacknowledgedTrips extends Command
{
    protected $signature = 'captains:remind-unacknowledged';

    protected $description = 'Remind captains to acknowledge trips given to them directly, and alert the team';

    public function handle(CaptainOfferService $offers): int
    {
        $this->info('Sent '.$offers->remindUnacknowledged().' acknowledge reminders.');

        return self::SUCCESS;
    }
}
