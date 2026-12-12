<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Models\User;
use App\Rules\PlainText;
use App\Support\Money;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A manual adjustment of an owner's balance (POST /admin/payouts/adjustments, PLAN §7.6, 7.5): the owner, a signed
 * amount in dollars (− takes money; never zero), the line the owner sees on their statement, a reason for the audit
 * log and the password. The form's idempotency key makes a double click write one entry.
 */
class AdjustBalanceRequest extends SensitiveActionRequest
{
    public const MAX_DOLLARS = 100000;

    public function authorize(): bool
    {
        return $this->user()->can('approve-payouts');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'owner' => ['required', 'string', 'size:26', Rule::exists('users', 'ulid')->where('role', Role::Owner->value)->whereNull('deleted_at')],
            'amount' => ['required', 'string', 'max:12', 'regex:/^-?\d{1,6}(\.\d{1,2})?$/'],
            'description' => ['required', 'string', 'min:5', 'max:200', new PlainText],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'owner.required' => 'Choose an owner.',
            'owner.exists' => 'Choose an owner.',
            'amount.required' => 'Enter the amount, like 150 or -150.00.',
            'amount.regex' => 'Enter the amount, like 150 or -150.00.',
            'description.required' => 'Write the line the owner sees on their statement.',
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
            if ($cents === 0 || abs($cents) > self::MAX_DOLLARS * 100) {
                $validator->errors()->add('amount', 'Enter an amount between -$100,000 and $100,000 (not zero).');
            }
        }];
    }

    public function owner(): User
    {
        return User::query()->where('ulid', $this->validated('owner'))->firstOrFail();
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
