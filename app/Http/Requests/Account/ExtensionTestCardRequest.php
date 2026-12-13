<?php

namespace App\Http\Requests\Account;

use App\Models\Booking;
use App\Models\BookingExtension;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The fake gateway's test card for a trip extension (local development and tests only — 404 with Stripe or in
 * production), like checkout's: only the brand, last 4, expiry and the decline flag; the number never leaves the page.
 */
class ExtensionTestCardRequest extends FormRequest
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
            'brand' => ['required', 'string', Rule::in(['Visa', 'Mastercard', 'Amex', 'Discover', 'Card'])],
            'last4' => ['required', 'string', 'digits:4'],
            'decline' => ['required', 'boolean'],
            'exp_month' => ['nullable', 'integer', 'between:1,12'],
            'exp_year' => ['nullable', 'integer', 'between:2000,2100'],
        ];
    }
}
