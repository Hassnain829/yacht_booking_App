<?php

namespace App\Http\Requests\Admin;

/** Take a trip off its captain (8.2): sensitive — a reason + the password, audit-logged. */
class RemoveCaptainRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('assign-captains');
    }
}
