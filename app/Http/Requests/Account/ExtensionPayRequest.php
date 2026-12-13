<?php

namespace App\Http\Requests\Account;

use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\CustomerPaymentMethod;
use App\Services\Payments\PaymentGateway;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Pay" for a trip extension (POST /account/trips/{booking}/extend/{extension}/pay, 8.5): the guest's own trip and
 * its own extension (else 404), and which card — one of the guest's own saved cards of the provider in use, or a new
 * one (`save_card`). Never an amount: the hold's total is QuoteService's.
 */
class ExtensionPayRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');
        $extension = $this->route('extension');
        Gate::authorize('view', $booking instanceof Booking ? $booking : abort(404));
        abort_unless($extension instanceof BookingExtension && $extension->booking_id === $booking->getKey(), 404);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'card' => ['nullable', 'string', 'size:26', Rule::exists('customer_payment_methods', 'ulid')->where('user_id', $this->user()->getKey())->where('provider', app(PaymentGateway::class)->name())],
            'save_card' => ['nullable', 'boolean'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('card') && $this->savedCard()?->isExpired()) {
                $validator->errors()->add('card', 'This card has expired. Choose another one or use a new card.');
            }
        }];
    }

    public function savedCard(): ?CustomerPaymentMethod
    {
        $ulid = $this->input('card');

        return is_string($ulid) && $ulid !== '' ? CustomerPaymentMethod::query()->where('ulid', strtolower($ulid))->where('user_id', $this->user()->getKey())->first() : null;
    }

    public function saveCard(): bool
    {
        return $this->savedCard() === null && $this->boolean('save_card');
    }
}
