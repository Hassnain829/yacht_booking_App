<?php

namespace App\Http\Requests\Admin;

use App\Enums\PayoutMethod;
use App\Rules\PlainText;
use Illuminate\Validation\Rule;

/**
 * The admin approves a withdrawal (POST /admin/payouts/{payout}/approve, PLAN 7.5, D26): by a Stripe Connect transfer
 * (sent at once), or by a bank transfer they already made — then its reference is required. A reason for the audit
 * log and the password. The amount and where it goes are never taken from the request.
 */
class ApprovePayoutRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approve-payouts');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'method' => ['required', 'string', Rule::enum(PayoutMethod::class)],
            'manual_reference' => [Rule::excludeIf($this->input('method') !== PayoutMethod::Manual->value), 'required', 'string', 'min:3', 'max:100', new PlainText],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'method.required' => 'Choose how the money is sent.',
            'manual_reference.required' => 'Enter the bank transfer\'s reference, so it can be traced.',
        ];
    }

    public function method(): PayoutMethod
    {
        return PayoutMethod::from((string) $this->validated('method'));
    }

    public function manualReference(): ?string
    {
        $reference = $this->validated('manual_reference');

        return is_string($reference) ? trim($reference) : null;
    }
}
