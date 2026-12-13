<?php

namespace App\Console\Commands;

use App\Services\TripReminderService;
use Illuminate\Console\Command;

/** The guest's and the captain's reminders about 24 hours before a trip (PLAN §11, 8.3). Every 15 minutes; once each. */
class SendTripReminders extends Command
{
    protected $signature = 'bookings:remind';

    protected $description = 'Send the 24-hour trip reminders to guests and their captains';

    public function handle(TripReminderService $reminders): int
    {
        $sent = $reminders->sendDue();
        $this->info("Sent {$sent['guests']} guest and {$sent['captains']} captain reminders.");

        return self::SUCCESS;
    }
}
