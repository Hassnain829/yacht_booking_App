<?php

namespace App\Http\Controllers\Account;

use App\Actions\Booking\ConfirmPaidBooking;
use App\Enums\ExtensionStatus;
use App\Enums\PaymentIntentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ExtendTripRequest;
use App\Http\Requests\Account\ExtensionPayRequest;
use App\Http\Requests\Account\ExtensionTestCardRequest;
use App\Http\Resources\Account\ExtensionPaymentResource;
use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\Payment;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\SavedCards;
use App\Services\TripExtensionService;
use App\Support\Payments\Intent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * "Extend your trip" (PLAN §7.9, 8.5) for the guest's own running trip: pick the extra hours (a hold — the time is
 * kept for a few minutes), then pay on its own page with a saved card or a new one. Only the provider's word confirms
 * it (ConfirmPaidExtension via ConfirmPaidBooking); the return page asks the provider, never trusts the redirect.
 */
class TripExtensionController extends Controller
{
    public function store(ExtendTripRequest $request, Booking $booking, TripExtensionService $extensions): RedirectResponse
    {
        try {
            $extension = $extensions->hold($booking, $request->user(), $request->hours(), (string) ($request->header('Idempotency-Key') ?? $request->input('idempotency_key')));
        } catch (ValidationException $e) {
            return redirect()->route('account.trips.show', $booking)->withFragment('extend')->withErrors($e->errors(), 'extend');
        }

        return redirect()->route('account.trips.extension.show', [$booking, $extension]);
    }

    public function show(Request $request, Booking $booking, BookingExtension $extension, PaymentGateway $gateway, SavedCards $cards): View|RedirectResponse
    {
        $this->authorizeExtension($booking, $extension);
        if ($extension->status === ExtensionStatus::Paid) {
            return redirect()->route('account.trips.show', $booking)->with('status', 'extended');
        }
        if (! $extension->isHolding()) {
            return redirect()->route('account.trips.show', $booking)->withFragment('extend')
                ->withErrors(['hours' => 'That hold on the extra time ended. Please pick the time again.'], 'extend');
        }

        return view('account.extension', [
            'trip' => $booking->load(['boat.harbor', 'experience']),
            'extension' => $extension,
            'savedCards' => $cards->for($request->user()),
            'data' => [
                'urls' => ['pay' => route('account.trips.extension.pay', [$booking, $extension])],
                'provider' => $gateway->name(),
                'publishableKey' => $gateway->publishableKey(),
                'holdExpiresAt' => $extension->hold_expires_at?->toIso8601ZuluString(),
                'serverNow' => now()->toIso8601ZuluString(),
                'amountCents' => $extension->total_cents,
                'currency' => config('payments.currency', 'usd'),
            ],
        ]);
    }

    public function pay(ExtensionPayRequest $request, Booking $booking, BookingExtension $extension, TripExtensionService $extensions): ExtensionPaymentResource
    {
        [$payment, $intent] = $extensions->preparePayment($extension, $request->user(), $request->savedCard(), $request->saveCard(),
            (string) ($request->header('Idempotency-Key') ?? $request->input('idempotency_key')));

        return new ExtensionPaymentResource(['payment' => $payment, 'intent' => $intent, 'extension' => $extension->setRelation('booking', $booking)]);
    }

    /** Back from the card step: ask the provider (a webhook may not have arrived yet), then show the trip. */
    public function complete(Request $request, Booking $booking, BookingExtension $extension, PaymentGateway $gateway, ConfirmPaidBooking $confirm): RedirectResponse
    {
        $this->authorizeExtension($booking, $extension);
        $payment = $extension->payment_id === null ? null : Payment::query()->find($extension->payment_id);
        if ($payment !== null && $payment->status->isOpen() && $payment->provider_intent_id !== null && $gateway->name() === $payment->provider) {
            $confirm->handle($payment, $gateway->retrieve($payment));
        }

        return $this->afterPayment($booking, $extension->refresh());
    }

    /** The fake gateway's test card (local development and tests only: 404 with Stripe or in production). */
    public function testCard(ExtensionTestCardRequest $request, Booking $booking, BookingExtension $extension, PaymentGateway $gateway, ConfirmPaidBooking $confirm): JsonResponse
    {
        abort_if($gateway->name() !== 'fake' || app()->isProduction(), 404);
        $payment = $extension->payment_id === null ? null : Payment::query()->whereKey($extension->payment_id)
            ->whereIn('status', [PaymentIntentStatus::RequiresPayment, PaymentIntentStatus::RequiresAction])->first();
        if ($payment === null) {
            throw ValidationException::withMessages(['card' => 'Start the payment again: press Pay.']);
        }
        if ($request->boolean('decline')) {
            $confirm->handle($payment, new Intent((string) $payment->provider_intent_id, PaymentIntentStatus::RequiresPayment, $payment->amount_cents, failureCode: 'card_declined', failureMessage: 'Your card was declined.'));

            throw ValidationException::withMessages(['card' => 'Your card was declined. Try another card.']);
        }
        $saved = $payment->provider_payment_method_id
            ? $request->user()->paymentMethods()->where('provider_payment_method_id', $payment->provider_payment_method_id)->first()
            : null;
        $confirm->handle($payment, new Intent(
            (string) $payment->provider_intent_id, PaymentIntentStatus::Succeeded, $payment->amount_cents,
            chargeId: 'fake_ch_'.FakeGateway::id(),
            cardBrand: $saved?->brand ?? strtolower((string) $request->validated('brand')),
            cardLast4: $saved?->last4 ?? (string) $request->validated('last4'),
            paymentMethodId: $saved?->provider_payment_method_id ?? ($payment->save_card ? 'fake_pm_'.FakeGateway::id() : null),
            cardExpMonth: $saved?->exp_month ?? (int) ($request->validated('exp_month') ?? 12),
            cardExpYear: $saved?->exp_year ?? (int) ($request->validated('exp_year') ?? now()->addYears(2)->year),
        ));

        return response()->json(['data' => ['redirect' => route('account.trips.extension.complete', [$booking, $extension])]]);
    }

    private function afterPayment(Booking $booking, BookingExtension $extension): RedirectResponse
    {
        $trip = redirect()->route('account.trips.show', $booking);

        return match (true) {
            $extension->status === ExtensionStatus::Paid => $trip->with('status', 'extended'),
            $extension->isHolding() => redirect()->route('account.trips.extension.show', [$booking, $extension])
                ->with('status', 'We are waiting for your bank to confirm the payment. This page updates when it does.'),
            default => $trip->withFragment('extend')->withErrors(['hours' => 'The extra time was not added. If your card was charged, we will refund it.'], 'extend'),
        };
    }

    private function authorizeExtension(Booking $booking, BookingExtension $extension): void
    {
        Gate::authorize('view', $booking);
        abort_unless($extension->booking_id === $booking->getKey(), 404);
    }
}
