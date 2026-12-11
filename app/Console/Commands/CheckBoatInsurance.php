<?php

namespace App\Console\Commands;

use App\Enums\BoatOwnership;
use App\Models\BoatInsurance;
use App\Notifications\InsuranceExpired;
use App\Notifications\InsuranceExpiringSoon;
use App\Services\AuditService;
use App\Services\ListingReviewService;
use App\Services\ListingWizard;
use App\Services\PublicCatalog;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * The nightly insurance check (PLAN 6.6, §7.7), for owner boats on the site:
 *  - the policy ends within 30 days → the owner is reminded once (renew it before bookings stop);
 *  - the policy ended → its status is "expired", the boat stops taking bookings (the Unavailable tag, so trips
 *    already booked stay), and the owner and the business are emailed. The team approving a new policy turns
 *    bookings back on (ListingReviewService::approveChanges).
 */
class CheckBoatInsurance extends Command
{
    protected $signature = 'listings:check-insurance';

    protected $description = 'Remind owners whose boat insurance ends soon and stop bookings on boats whose insurance expired';

    public const REMIND_DAYS = 30;

    public function handle(AuditService $audit, SettingsService $settings): int
    {
        $today = CarbonImmutable::now(config('app.display_timezone'))->startOfDay();
        $live = fn (Builder $query) => $query->where('ownership', BoatOwnership::Owner)->whereIn('status', ListingWizard::LIVE);

        $reminded = 0;
        BoatInsurance::query()->whereHas('boat', $live)->whereNull('reminded_at')->where('status', '!=', 'expired')
            ->whereBetween('expires_on', [$today->toDateString(), $today->addDays(self::REMIND_DAYS)->toDateString()])
            ->with('boat.owner')->each(function (BoatInsurance $insurance) use (&$reminded) {
                $insurance->forceFill(['reminded_at' => now()])->save();
                $insurance->boat->owner?->notify(new InsuranceExpiringSoon($insurance->boat));
                $reminded++;
            });

        $expired = 0;
        $business = (string) ($settings->all()['business_email'] ?? '');
        BoatInsurance::query()->whereHas('boat', $live)->where('status', '!=', 'expired')->where('expires_on', '<', $today->toDateString())
            ->with('boat.owner')->each(function (BoatInsurance $insurance) use (&$expired, $audit, $business) {
                $boat = $insurance->boat;
                DB::transaction(function () use ($insurance, $boat, $audit) {
                    $insurance->forceFill(['status' => 'expired'])->save();
                    $before = $boat->only(['booking_enabled', 'unavailable_reason']);
                    $boat->forceFill(['booking_enabled' => false, 'unavailable_reason' => ListingReviewService::INSURANCE_EXPIRED])->save();
                    $audit->record('boat.insurance_expired', $boat, $before, $boat->only(['booking_enabled', 'unavailable_reason']) + ['expires_on' => $insurance->expires_on?->toDateString()]);
                });
                PublicCatalog::flushAfterCommit();
                $boat->owner?->notify(new InsuranceExpired($boat));
                if ($business !== '') {
                    Notification::route('mail', $business)->notify(new InsuranceExpired($boat));
                }
                $expired++;
            });

        $this->info("Reminded {$reminded}, expired {$expired}.");

        return self::SUCCESS;
    }
}
