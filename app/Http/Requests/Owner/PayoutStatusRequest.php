<?php

namespace App\Http\Requests\Owner;

use Illuminate\Foundation\Http\FormRequest;

/** "Check again with Stripe" after the owner comes back from Stripe's form (PLAN 7.1). It sends nothing: Stripe answers. */
class PayoutStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-owner-area') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
