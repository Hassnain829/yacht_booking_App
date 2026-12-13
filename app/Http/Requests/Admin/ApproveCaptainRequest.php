<?php

namespace App\Http\Requests\Admin;

/** Approve a captain's application (Admin → Captains, 8.1): a reason + the password, and the pay rate (per hour). */
class ApproveCaptainRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('captain'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + ['pay_rate' => ['required', 'numeric', 'decimal:0,2', 'between:1,1000']];
    }
}
