<?php

namespace App\Console\Commands;

use App\Services\BookingService;
use Illuminate\Console\Command;

/**
 * Trips that ended become completed (PLAN §7.3, 7.3), every five minutes: the booking's history says so, and the
 * guest can report a problem from their trip page for the next 72 hours (7.4).
 */
class CompleteTrips extends Command
{
    protected $signature = 'bookings:complete';

    protected $description = 'Mark confirmed trips whose end time has passed as completed';

    public function handle(BookingService $bookings): int
    {
        $this->info('Completed '.$bookings->completeEndedTrips().' trips.');

        return self::SUCCESS;
    }
}
