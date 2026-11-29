<?php

namespace Tests\Feature\Phase5;

use App\Actions\Booking\CancelBooking;
use App\Enums\BookingStatus;
use App\Enums\PaymentIntentStatus;
use App\Enums\RefundStatus;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\CustomerPaymentMethod;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\PublicCatalog;
use App\Support\StartTimes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesStripeApi;
use Tests\Concerns\SeedsPublicCatalog;
use Tests\TestCase;

/**
 * Phase 5 QA — the Stripe test-card matrix through the real StripeGateway (stripe-php against a stand-in for
 * Stripe's API): the intent is made for the guest's Stripe Customer with the payment's idempotency key; a bank
 * check (3-D Secure), a decline and insufficient funds keep the hold and say why; success confirms the booking with
 * the card, the fee and the saved card. A saved card pays as itself; refunds go to Stripe with their own key, and
 * Stripe refusing one marks it failed.
 */
class StripeCardMatrixTest extends TestCase
{
    use FakesStripeApi, RefreshDatabase, SeedsPublicCatalog;

    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-05-03 10:00:00', 'America/Chicago'));
        $this->seedPublicCatalog();
        $azure = Boat::query()->where('slug', 'azure')->sole();
        $azure->forceFill(['allow_multiple_bookings' => true])->save();
        foreach (range(0, 6) as $day) {
            $azure->availabilityRules()->create(['weekday' => $day, 'is_open' => true, 'start_times' => StartTimes::defaults()]);
        }
        PublicCatalog::flush();
        $this->guest = User::factory()->create(['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com', 'phone' => '(312) 555-0101']);
        $this->fakeStripeApi();
    }

    private function hold(string $date = '2027-05-12'): Booking
    {
        $this->actingAs($this->guest)->post('/checkout', ['yacht' => 'azure', 'date' => $date, 'time' => '12:00', 'hours' => 3, 'guests' => 6, 'idempotency_key' => (string) Str::uuid()]);

        return Booking::query()->latest('id')->firstOrFail();
    }

    /** @param  array<string, mixed>  $extra */
    private function pay(Booking $booking, array $extra = []): TestResponse
    {
        return $this->actingAs($this->guest)->withHeader('Idempotency-Key', (string) Str::uuid())->postJson("/checkout/{$booking->ulid}/pay", $extra + [
            'addons' => [], 'gratuity' => 18, 'first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com', 'phone' => '(312) 555-0101', 'agree' => true,
        ]);
    }

    public function test_the_card_matrix_bank_check_decline_insufficient_funds_then_success(): void
    {
        $booking = $this->hold();
        $this->stripeAnswers('POST /v1/customers', ['id' => 'cus_test_1', 'object' => 'customer']);
        $this->stripeAnswers('POST /v1/payment_intents', $this->stripeIntent('requires_payment_method', 1));

        $start = $this->pay($booking, ['save_card' => true])->assertOk()->json('data');
        $booking->refresh();
        $payment = Payment::query()->sole();
        $create = $this->lastStripeRequest('POST /v1/payment_intents');
        $this->assertSame(['stripe', 'pi_test_1_secret_1', null], [$start['provider'], $start['client_secret'], $start['payment_method']]);
        $this->assertSame([$booking->total_cents, 'usd', 'cus_test_1', 'off_session', $booking->ulid], [$create['params']['amount'], $create['params']['currency'], $create['params']['customer'], $create['params']['setup_future_usage'], $create['params']['metadata']['booking']]);
        $this->assertSame($payment->idempotency_key, $create['idempotency_key'], 'a retry never makes a second intent');
        $this->assertSame('cus_test_1', $this->guest->fresh()->stripe_customer_id);

        $total = $booking->total_cents;
        $this->stripeAnswers('GET /v1/payment_intents/pi_test_1', $this->stripeIntent('requires_action', $total)); // 4000 0027 6000 3184: 3-D Secure
        $this->stripeAnswers('GET /v1/payment_intents/pi_test_1', $this->stripeIntent('requires_payment_method', $total, ['last_payment_error' => ['type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'generic_decline', 'message' => 'Your card was declined.']]));
        $this->stripeAnswers('GET /v1/payment_intents/pi_test_1', $this->stripeIntent('requires_payment_method', $total, ['last_payment_error' => ['type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'message' => 'Your card has insufficient funds.']]));
        $this->stripeAnswers('GET /v1/payment_intents/pi_test_1', $this->stripeIntent('succeeded', $total, [
            'payment_method' => 'pm_test_visa',
            'latest_charge' => ['id' => 'ch_test_1', 'object' => 'charge', 'payment_method_details' => ['type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 4, 'exp_year' => 2030]], 'balance_transaction' => ['id' => 'txn_1', 'object' => 'balance_transaction', 'fee' => 6230]],
        ]));

        $this->get("/checkout/{$booking->ulid}/complete")->assertOk();
        $this->assertSame([PaymentIntentStatus::RequiresAction, BookingStatus::Hold], [$payment->fresh()->status, $booking->fresh()->status]);
        $this->assertSame(['latest_charge.balance_transaction'], $this->lastStripeRequest('GET /v1/payment_intents/pi_test_1')['params']['expand']);

        $this->get("/checkout/{$booking->ulid}/complete")->assertOk()->assertSee('Your card was declined.');
        $this->get("/checkout/{$booking->ulid}/complete")->assertOk()->assertSee('Your card has insufficient funds.');
        $this->assertSame([BookingStatus::Hold, 'card_declined'], [$booking->fresh()->status, $payment->fresh()->failure_code], 'the time is still held');

        $this->get("/checkout/{$booking->ulid}/complete")->assertRedirect(route('bookings.confirmation', $booking));
        $payment->refresh();
        $this->assertSame([BookingStatus::Confirmed, PaymentIntentStatus::Succeeded], [$booking->fresh()->status, $payment->status]);
        $this->assertSame(['visa', '4242', 'pm_test_visa', 6230, null], [$payment->card_brand, $payment->card_last4, $payment->provider_payment_method_id, $payment->fee_cents, $payment->failure_code]);
        $saved = CustomerPaymentMethod::query()->sole();
        $this->assertSame(['stripe', 'pm_test_visa', '4242', 4, 2030, true], [$saved->provider, $saved->provider_payment_method_id, $saved->last4, $saved->exp_month, $saved->exp_year, $saved->is_default]);
    }

    public function test_a_saved_stripe_card_pays_as_itself(): void
    {
        $this->guest->forceFill(['stripe_customer_id' => 'cus_test_1'])->save();
        $card = CustomerPaymentMethod::factory()->for($this->guest)->default()->create(['provider' => 'stripe', 'provider_payment_method_id' => 'pm_test_saved']);
        $booking = $this->hold();
        $this->stripeAnswers('POST /v1/payment_intents', $this->stripeIntent('requires_payment_method', 1, ['payment_method' => 'pm_test_saved']));

        $this->get("/checkout/{$booking->ulid}")->assertOk()->assertSee('Visa •••• 4242')->assertSee('js.stripe.com/v3', false);
        $this->pay($booking, ['card' => $card->ulid, 'save_card' => true])->assertOk()->assertJsonPath('data.payment_method', 'pm_test_saved');

        $create = $this->lastStripeRequest('POST /v1/payment_intents');
        $this->assertSame(['cus_test_1', 'pm_test_saved'], [$create['params']['customer'], $create['params']['payment_method']]);
        $this->assertArrayNotHasKey('setup_future_usage', $create['params'], 'a saved card isn\'t saved again');
        $this->assertCount(0, collect($this->stripeRequests)->where('path', '/v1/customers'), 'the guest\'s customer is reused');
    }

    public function test_refunds_go_to_stripe_once_and_a_refusal_is_kept(): void
    {
        $booking = $this->hold();
        $payment = tap((new Payment)->forceFill([
            'booking_id' => $booking->id, 'user_id' => $this->guest->id, 'provider' => 'stripe', 'provider_intent_id' => 'pi_test_paid', 'amount_cents' => $booking->total_cents,
            'status' => PaymentIntentStatus::Succeeded, 'fee_cents' => 6230, 'paid_at' => now(), 'idempotency_key' => (string) Str::uuid(),
        ]))->save();
        $booking->forceFill(['status' => BookingStatus::Confirmed, 'amount_paid_cents' => $booking->total_cents, 'hold_expires_at' => null])->save();
        app(CancelBooking::class)->byGuest($booking, $this->guest, 'plans', null, (string) Str::uuid());
        $refund = Refund::query()->sole();
        $this->assertSame($booking->total_cents - 6230, $refund->amount_cents, 'Stripe\'s real fee is kept back');
        $this->assertCount(0, collect($this->stripeRequests)->where('path', '/v1/refunds'), 'nothing goes to Stripe before the admin approves');

        $admin = User::factory()->admin()->create();
        $this->stripeAnswers('POST /v1/refunds', ['id' => 're_test_1', 'object' => 'refund', 'status' => 'pending', 'amount' => $refund->amount_cents]);
        $this->actingAs($admin)->post("/admin/bookings/{$booking->reference}/refunds/{$refund->ulid}/approve", ['amount' => number_format($refund->amount_cents / 100, 2, '.', ''), 'reason' => 'Policy refund approved.', 'password' => 'password', 'dialog' => 'x'])->assertRedirect();

        $sent = $this->lastStripeRequest('POST /v1/refunds');
        $this->assertSame(['pi_test_paid', $refund->amount_cents, 'requested_by_customer', $refund->ulid], [$sent['params']['payment_intent'], $sent['params']['amount'], $sent['params']['reason'], $sent['params']['metadata']['refund']]);
        $this->assertSame($refund->idempotency_key, $sent['idempotency_key']);
        $this->assertSame([RefundStatus::Pending, 're_test_1', 0], [$refund->fresh()->status, $refund->fresh()->provider_refund_id, $booking->fresh()->amount_refunded_cents], 'counted when Stripe says it succeeded');

        $this->stripeAnswers('POST /v1/refunds', ['error' => ['type' => 'invalid_request_error', 'code' => 'amount_too_large', 'message' => 'Refund amount is greater than unrefunded amount on charge.']], 400);
        $this->post("/admin/bookings/{$booking->reference}/refunds", ['cause' => 'complaint', 'amount' => '50', 'reason' => 'Goodwill for the delay.', 'password' => 'password', 'dialog' => 'booking-refund', 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHas('error', fn ($error) => str_contains($error, 'Refund amount is greater than unrefunded amount on charge.'));
        $this->assertSame(RefundStatus::Failed, Refund::query()->latest('id')->first()->status);
    }
}
