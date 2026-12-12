<?php

namespace App\Http\Requests\Admin;

/** Send a withdrawal again (PLAN 7.5): a failed Stripe transfer, or one Stripe never answered. Reason + password. */
class RetryPayoutRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approve-payouts');
    }
}
