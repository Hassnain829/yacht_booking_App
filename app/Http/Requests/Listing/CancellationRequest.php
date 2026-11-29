<?php

namespace App\Http\Requests\Listing;

use App\Models\CancellationPolicy;
use Illuminate\Validation\Rule;

/** The cancellation policy: one of the active policies (Flexible, Moderate, Strict) by its slug (PLAN 6.2). */
class CancellationRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return ['cancellation' => ['required', 'string', 'max:60', Rule::in(CancellationPolicy::query()->where('is_active', true)->pluck('slug')->all())]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['cancellation.required' => 'Select one cancellation policy option.', 'cancellation.in' => 'Select one cancellation policy option.'];
    }
}
