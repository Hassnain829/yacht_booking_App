<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;
use App\Support\Money;
use Illuminate\Validation\Validator;

/**
 * A manual adjustment of a captain's balance (POST /admin/captains/{captain}/pay/adjust, PLAN 8.4): a signed amount
 * in dollars (− takes money; never zero), the line the captain sees, a reason for the audit log and the password. The
 * form's idempotency key makes a double click write one entry.
 */
class AdjustCaptainPayRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approve-payouts');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'amount' => ['required', 'string', 'max:12', 'regex:/^-?\d{1,6}(\.\d{1,2})?$/'],
            'description' => ['required', 'string', 'min:5', 'max:200', new PlainText],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'amount.required' => 'Enter the amount, like 50 or -50.00.',
            'amount.regex' => 'Enter the amount, like 50 or -50.00.',
            'description.required' => 'Write the line the captain sees.',
            'description.min' => 'Please write a little more (at least 5 characters).',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('amount')) {
                return;
            }
            $cents = $this->amountCents();
            if ($cents === 0 || abs($cents) > AdjustBalanceRequest::MAX_DOLLARS * 100) {
                $validator->errors()->add('amount', 'Enter an amount between -$100,000 and $100,000 (not zero).');
            }
        }];
    }

    public function amountCents(): int
    {
        return (int) Money::toCents($this->input('amount'));
    }

    public function description(): string
    {
        return trim((string) $this->validated('description'));
    }

    public function formKey(): string
    {
        return (string) $this->input('idempotency_key');
    }
}
