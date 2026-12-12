<?php

namespace App\Console\Commands;

use App\Notifications\ReconcileProblems;
use App\Services\Payments\Reconciler;
use App\Services\SettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * The nightly payments check (PLAN 5.5): our payments and refunds against the provider (Reconciler). Prints what it
 * did; when something needs a person (a booking whose refunds don't add up, a webhook that failed, a provider
 * error) the business is emailed. Scheduled daily in routes/console.php.
 */
class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Check payments, refunds and owner withdrawals against the payment provider';

    public function handle(Reconciler $reconciler, SettingsService $settings): int
    {
        $report = $reconciler->run();

        $this->info(sprintf(
            'Payments synced: %d · fees filled: %d · refunds sent: %d · refunds synced: %d · withdrawals sent again: %d · bookings to check: %d · failed webhooks: %d · errors: %d',
            $report['payments_synced'], $report['fees_filled'], $report['refunds_sent'], $report['refunds_synced'], $report['withdrawals_sent'],
            count($report['mismatched_bookings']), $report['failed_webhooks'], count($report['errors']),
        ));

        $business = (string) ($settings->all()['business_email'] ?? '');
        if ($business !== '' && ($report['mismatched_bookings'] !== [] || $report['failed_webhooks'] > 0 || $report['errors'] !== [])) {
            Notification::route('mail', $business)->notify(new ReconcileProblems($report));
        }

        return self::SUCCESS;
    }
}
