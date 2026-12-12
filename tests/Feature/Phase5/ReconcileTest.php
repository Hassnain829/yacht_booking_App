<?php

namespace Tests\Feature\Phase5;

use App\Enums\BookingStatus;
use App\Enums\PaymentIntentStatus;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\WebhookEvent;
use App\Notifications\ReconcileProblems;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentGateway;
use App\Support\Payments\Intent;
use App\Support\Payments\ProviderRefund;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 5.5 — the nightly payments check (`payments:reconcile`): stuck payments and refunds are asked again, the
 * provider's card fee is filled in, a refund that was approved but never sent is sent with its own key, and
 * what needs a person (refund totals that don't add up, failed webhooks) is emailed to the business.
 */
class ReconcileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-05-03 10:00:00', 'UTC'));
        // The provider's answers: a stuck payment went through, a stuck refund succeeded, the fee is known.
        $this->app->instance(PaymentGateway::class, new class extends FakeGateway
        {
            public function name(): string
            {
                return 'stripe';
            }

            public function retrieve(Payment $payment): Intent
            {
                return new Intent((string) $payment->provider_intent_id, PaymentIntentStatus::Succeeded, $payment->amount_cents, chargeId: 'ch_1', cardBrand: 'visa', cardLast4: '4242', feeCents: 2930);
            }

            public function retrieveRefund(string $refundId): ProviderRefund
            {
                return new ProviderRefund($refundId, RefundStatus::Succeeded);
            }
        });
    }

    /** @param  array<string, mixed>  $attributes */
    private function payment(Booking $booking, array $attributes): Payment
    {
        return tap((new Payment)->forceFill($attributes + [
            'booking_id' => $booking->id, 'provider' => 'stripe', 'provider_intent_id' => 'pi_'.Str::lower((string) Str::ulid()), 'amount_cents' => 100000,
            'idempotency_key' => (string) Str::uuid(),
        ]))->save();
    }

    public function test_the_nightly_check_finishes_what_was_left_behind(): void
    {
        $held = Booking::factory()->hold(CarbonImmutable::now()->addHours(2))->create();
        $stuck = $this->payment($held, ['status' => PaymentIntentStatus::Processing]);
        $stuck->forceFill(['updated_at' => now()->subHours(2)])->save();

        $paid = Booking::factory()->create(['amount_paid_cents' => 100000, 'total_cents' => 100000]);
        $noFee = $this->payment($paid, ['status' => PaymentIntentStatus::Succeeded, 'paid_at' => now()->subDay()]);
        $neverSent = Refund::factory()->for($paid)->create(['amount_cents' => 30000, 'status' => RefundStatus::Pending]);
        $neverSent->forceFill(['updated_at' => now()->subMinutes(30)])->save();

        $other = Booking::factory()->create(['amount_paid_cents' => 100000, 'total_cents' => 100000]);
        $otherPayment = $this->payment($other, ['status' => PaymentIntentStatus::Succeeded, 'paid_at' => now()->subDay(), 'fee_cents' => 3000]);
        $processing = Refund::factory()->for($other)->create(['payment_id' => $otherPayment->id, 'amount_cents' => 20000, 'status' => RefundStatus::Pending, 'provider_refund_id' => 're_stuck']);
        $processing->forceFill(['updated_at' => now()->subHours(3)])->save();

        $this->artisan('payments:reconcile')->expectsOutputToContain('Payments synced: 1 · fees filled: 1 · refunds sent: 1 · refunds synced: 1 · withdrawals sent again: 0 · bookings to check: 0 · failed webhooks: 0 · errors: 0')->assertSuccessful();

        $this->assertSame([PaymentIntentStatus::Succeeded, BookingStatus::Confirmed], [$stuck->fresh()->status, $held->fresh()->status]);
        $this->assertSame(2930, $noFee->fresh()->fee_cents);
        $this->assertSame([RefundStatus::Succeeded, 30000], [$neverSent->fresh()->status, $paid->fresh()->amount_refunded_cents]);
        $this->assertSame([RefundStatus::Succeeded, 20000], [$processing->fresh()->status, $other->fresh()->amount_refunded_cents]);
        Notification::assertNotSentTo(new AnonymousNotifiable, ReconcileProblems::class);

        $this->artisan('payments:reconcile')->expectsOutputToContain('Payments synced: 0 · fees filled: 0 · refunds sent: 0 · refunds synced: 0')->assertSuccessful();
        $this->assertSame(30000, $paid->fresh()->amount_refunded_cents, 'nothing counted twice');
    }

    public function test_what_needs_a_person_is_emailed(): void
    {
        Booking::factory()->create(['reference' => 'CYB-ODD444', 'amount_refunded_cents' => 5000]);
        (new WebhookEvent)->forceFill(['provider' => 'stripe', 'event_id' => 'evt_failed', 'type' => 'refund.updated', 'payload' => [], 'received_at' => now()->subHours(2), 'error' => 'boom'])->save();

        $this->artisan('payments:reconcile')->expectsOutputToContain('bookings to check: 1 · failed webhooks: 1')->assertSuccessful();
        Notification::assertSentTo(new AnonymousNotifiable, ReconcileProblems::class, function (ReconcileProblems $mail, array $channels, AnonymousNotifiable $to) {
            $text = implode(' ', $mail->toMail($to)->introLines);

            return $to->routes['mail'] === 'hello@chicagoyachtbooking.com' && str_contains($text, 'CYB-ODD444') && str_contains($text, 'failed');
        });
    }
}
