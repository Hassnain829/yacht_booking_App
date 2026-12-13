<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;
use App\Support\Money;
use Illuminate\Validation\Validator;

/**
 * The team records a bank transfer it sent a captain (POST /admin/captains/{captain}/pay, PLAN 8.4, D31): the amount
 * in dollars (WithdrawalService checks it against what the captain is owed, under their row lock), the bank transfer's
 * reference, a reason for the audit log and the password. The form's idempotency key records one payment per form.
 */
class PayCaptainRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approve-payouts');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'amount' => ['required', 'string', 'max:12', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'bank_reference' => ['required', 'string', 'min:3', 'max:80', new PlainText],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'amount.required' => 'Enter the amount you sent, like 250 or 250.00.',
            'amount.regex' => 'Enter the amount you sent, like 250 or 250.00.',
            'bank_reference.required' => 'Enter the bank transfer\'s reference.',
            'bank_reference.min' => 'Enter the bank transfer\'s reference.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('amount') && $this->amountCents() < 1) {
                $validator->errors()->add('amount', 'Enter the amount you sent, like 250 or 250.00.');
            }
        }];
    }

    public function amountCents(): int
    {
        return (int) Money::toCents($this->input('amount'));
    }

    public function bankReference(): string
    {
        return trim((string) $this->validated('bank_reference'));
    }

    public function formKey(): string
    {
        return (string) $this->input('idempotency_key');
    }
}
