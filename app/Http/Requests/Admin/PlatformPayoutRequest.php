<?php

namespace App\Http\Requests\Admin;

use App\Support\Money;

/**
 * "Pay out my share" (POST /admin/finance/payout, D27): the amount in dollars (PlatformFinance caps it at what the
 * Stripe balance holds beyond what is owed to owners), a reason for the audit log and the password; the route needs
 * two-factor login. The bank is never taken from the request — it is the one in the Stripe Dashboard.
 */
class PlatformPayoutRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approve-payouts');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:10000000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'amount.required' => 'Enter the amount to pay out.',
            'amount.min' => 'Pay out at least $1.',
        ];
    }

    public function amountCents(): int
    {
        return (int) Money::toCents($this->validated('amount'));
    }
}
