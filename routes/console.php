<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| On the server one cron job runs `php artisan schedule:run` every minute (CLAUDE.md, PLAN §12).
*/

// Queued emails (security emails, and later booking emails): a short worker each minute — shared hosting has no daemon.
Schedule::command('queue:work --stop-when-empty --tries=3 --backoff=60 --max-time=55')->everyMinute()->withoutOverlapping();

// Holds that ran out become expired and their open payment forms are cancelled (PLAN §7.3, 4.5).
Schedule::command('bookings:expire-holds')->everyMinute()->withoutOverlapping();

// Trips that ended become completed (7.3), so the guest can report a problem for the next 72 hours (7.4).
Schedule::command('bookings:complete')->everyFiveMinutes()->withoutOverlapping();

// The owners' 72-hour release (7.3): pending earnings become available, unless a report, a refund waiting or a
// chargeback holds the trip.
Schedule::command('ledger:release')->hourly()->withoutOverlapping();

// The nightly payments check (5.5): stuck payments and refunds asked again, missing card fees filled in, problems
// emailed to the business. 3:30 AM Chicago time, when nobody is booking.
Schedule::command('payments:reconcile')->dailyAt('03:30')->timezone('America/Chicago')->withoutOverlapping();

// The nightly insurance check (6.6): owners reminded 30 days before their boat's policy ends; an expired policy stops
// the boat's bookings until the team approves a new one. 7 AM Chicago time.
Schedule::command('listings:check-insurance')->dailyAt('07:00')->timezone('America/Chicago')->withoutOverlapping();

// Captains (8.1–8.2): trip offers past their deadline expire (the team is told when a trip is left without a captain),
// trips given directly and not acknowledged get one reminder, and licenses are checked every night (7:15 AM Chicago).
Schedule::command('captains:expire-offers')->everyMinute()->withoutOverlapping();
Schedule::command('captains:remind-unacknowledged')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('captains:check-licenses')->dailyAt('07:15')->timezone('America/Chicago')->withoutOverlapping();

// 8.3: the guest's and the captain's reminders about 24 hours before a trip, and the team's morning list of trips in the
// next 7 days still without a captain (8 AM Chicago).
Schedule::command('bookings:remind')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('captains:unstaffed-digest')->dailyAt('08:00')->timezone('America/Chicago')->withoutOverlapping();

// Delete rows past their retention, e.g. login_events older than a year (LoginEvent::prunable).
Schedule::command('model:prune')->daily();
