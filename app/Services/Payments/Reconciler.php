<?php

namespace App\Services\Payments;

use App\Actions\Booking\ConfirmPaidBooking;
use App\Enums\PaymentIntentStatus;
use App\Enums\PayoutStatus;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Refund;
use App\Models\WebhookEvent;
use App\Services\RefundService;
use App\Services\WithdrawalService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The nightly check of our records against the payment provider (PLAN 5.5) — for what a missed or failed webhook,
 * or a crash between our database and the provider, can leave behind:
 *
 *  - payments still processing / waiting for a bank check after an hour: asked again (ConfirmPaidBooking);
 *  - paid payments without the provider's card fee: the fee is filled in;
 *  - approved refunds never sent (no provider id): sent again with their own idempotency key (never twice);
 *  - refunds still processing after an hour: asked again (RefundService::applyStatus);
 *  - owner withdrawals still being sent after 10 minutes (Stripe never answered): sent again with the same key, so
 *    Stripe answers with the first result instead of transferring twice (7.5);
 *  - bookings whose refunded total doesn't match their succeeded refunds, and webhook events that failed: reported.
 *
 * Only the provider in use is asked. Nothing is changed on the provider's side except resending a stuck refund.
 */
class Reconciler
{
    public function __construct(
        private PaymentGateway $gateway,
        private ConfirmPaidBooking $confirm,
        private RefundService $refunds,
        private WithdrawalService $withdrawals,
    ) {}

    /**
     * @return array{payments_synced: int, fees_filled: int, refunds_sent: int, refunds_synced: int, withdrawals_sent: int, mismatched_bookings: list<string>, failed_webhooks: int, errors: list<string>}
     */
    public function run(): array
    {
        $report = ['payments_synced' => 0, 'fees_filled' => 0, 'refunds_sent' => 0, 'refunds_synced' => 0, 'withdrawals_sent' => 0, 'mismatched_bookings' => [], 'failed_webhooks' => 0, 'errors' => []];
        $provider = $this->gateway->name();
        $hourAgo = now()->subHour();

        Payment::query()->where('provider', $provider)->whereIn('status', [PaymentIntentStatus::Processing, PaymentIntentStatus::RequiresAction])
            ->where('updated_at', '<=', $hourAgo)->whereNotNull('provider_intent_id')->orderBy('id')
            ->each(function (Payment $payment) use (&$report) {
                $this->attempt($report, "payment {$payment->ulid}", function () use ($payment, &$report) {
                    $intent = $this->gateway->retrieve($payment);
                    if ($intent->status !== $payment->status) {
                        $this->confirm->handle($payment, $intent);
                        $report['payments_synced']++;
                    }
                });
            });

        if ($provider === 'stripe') {
            Payment::query()->where('provider', $provider)->where('status', PaymentIntentStatus::Succeeded)->whereNull('fee_cents')
                ->whereNotNull('provider_intent_id')->orderBy('id')
                ->each(function (Payment $payment) use (&$report) {
                    $this->attempt($report, "fee {$payment->ulid}", function () use ($payment, &$report) {
                        $fee = $this->gateway->retrieve($payment)->feeCents;
                        if ($fee !== null) {
                            $payment->forceFill(['fee_cents' => $fee])->save();
                            $report['fees_filled']++;
                        }
                    });
                });
        }

        Refund::query()->where('status', RefundStatus::Pending)->where('updated_at', '<=', now()->subMinutes(10))->orderBy('id')
            ->each(function (Refund $refund) use (&$report, $hourAgo) {
                $this->attempt($report, "refund {$refund->ulid}", function () use ($refund, &$report, $hourAgo) {
                    if ($refund->provider_refund_id === null) {
                        $this->refunds->send($refund, notify: true);
                        $report['refunds_sent']++;
                    } elseif ($refund->updated_at->lessThanOrEqualTo($hourAgo)) {
                        $answer = $this->gateway->retrieveRefund($refund->provider_refund_id);
                        $this->refunds->applyStatus($refund, $answer->status, $answer->failureReason);
                        $report['refunds_synced']++;
                    }
                });
            });

        Payout::query()->where('status', PayoutStatus::Processing)->whereNull('provider_transfer_id')->where('updated_at', '<=', now()->subMinutes(10))->orderBy('id')
            ->each(function (Payout $payout) use (&$report) {
                $this->attempt($report, "withdrawal {$payout->ulid}", function () use ($payout, &$report) {
                    $this->withdrawals->send($payout);
                    $report['withdrawals_sent']++;
                });
            });

        Booking::query()->where('amount_refunded_cents', '>', 0)->orWhereHas('refunds', fn ($query) => $query->where('status', RefundStatus::Succeeded))
            ->withSum(['refunds as succeeded_refunds' => fn ($query) => $query->where('status', RefundStatus::Succeeded)], 'amount_cents')
            ->orderBy('id')
            ->each(function (Booking $booking) use (&$report) {
                if ((int) $booking->succeeded_refunds !== (int) $booking->amount_refunded_cents) {
                    $report['mismatched_bookings'][] = $booking->reference;
                }
            });

        $report['failed_webhooks'] = WebhookEvent::query()->whereNull('processed_at')->where('received_at', '<=', $hourAgo)->count();

        if ($report['mismatched_bookings'] !== [] || $report['failed_webhooks'] > 0 || $report['errors'] !== []) {
            Log::warning('Payments reconcile found problems', $report);
        }

        return $report;
    }

    /** @param  array<string, mixed>  $report */
    private function attempt(array &$report, string $what, callable $step): void
    {
        try {
            $step();
        } catch (Throwable $exception) {
            $report['errors'][] = "{$what}: ".mb_substr($exception->getMessage(), 0, 200);
        }
    }
}
