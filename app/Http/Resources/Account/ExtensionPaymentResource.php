<?php

namespace App\Http\Resources\Account;

use App\Http\Resources\ApiResource;
use App\Models\BookingExtension;
use App\Models\Payment;
use App\Support\Payments\Intent;
use Illuminate\Http\Request;

/**
 * What the browser needs to pay for a trip extension (8.5), the same shape as checkout's PaymentStartResource: the
 * provider, Stripe's client secret (never stored on our side), the guest's own saved card id, the amount (the hold's
 * total) and where to go afterwards; the fake gateway gets its test card endpoint instead.
 */
class ExtensionPaymentResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Payment $payment */
        $payment = $this->resource['payment'];
        /** @var Intent $intent */
        $intent = $this->resource['intent'];
        /** @var BookingExtension $extension */
        $extension = $this->resource['extension'];
        $params = [$extension->booking, $extension];

        return [
            'payment' => $payment->ulid,
            'provider' => $payment->provider,
            'client_secret' => $payment->provider === 'stripe' ? $intent->clientSecret : null,
            'payment_method' => $payment->provider === 'stripe' ? $payment->provider_payment_method_id : null,
            'amount_cents' => $payment->amount_cents,
            'currency' => $payment->currency,
            'return_url' => route('account.trips.extension.complete', $params),
            'test_card_url' => $payment->provider === 'fake' ? route('account.trips.extension.test-card', $params) : null,
        ];
    }
}
