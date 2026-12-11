<?php

namespace App\Http\Requests\Owner;

use App\Http\Requests\Admin\SensitiveActionRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Opening Stripe for the owner's payout account (PLAN 7.1): "Connect payouts", "Continue setup", "Manage on
 * Stripe". A payout account decides where the owner's money goes, so a stolen session must not be enough: the
 * route needs two-factor login, and the password is asked again unless it was confirmed in the last 3 hours (the
 * same window and session key as `password.confirm`). Nothing else is taken from the request.
 */
class PayoutAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-owner-area') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'password' => [Rule::requiredIf(SensitiveActionRequest::needsPassword()), 'nullable', 'string', 'max:128', 'current_password:web'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'password.required' => 'Please enter your password to confirm.',
            'password.current_password' => 'That password is not correct.',
        ];
    }

    protected function passedValidation(): void
    {
        if (filled($this->input('password'))) {
            $this->session()->passwordConfirmed();
        }
    }
}
