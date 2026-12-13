<?php

namespace App\Http\Requests\Account;

use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * "Extend your trip" (POST /account/trips/{booking}/extend, PLAN §7.9, 8.5): the guest's own trip only (else 404),
 * whole hours only (R14 — a half hour is refused). Never a price: TripExtensionService checks the hours are free and
 * QuoteService prices them. The `idempotent` middleware and the hold's unique key stop a double hold.
 */
class ExtendTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');
        Gate::authorize('view', $booking instanceof Booking ? $booking : abort(404));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'hours' => ['required', 'integer', 'between:1,12'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'hours.required' => 'Choose how much time to add.',
            'hours.integer' => 'Trips are extended by whole hours.',
            'hours.between' => 'Choose how much time to add.',
        ];
    }

    public function hours(): int
    {
        return (int) $this->validated('hours');
    }
}
