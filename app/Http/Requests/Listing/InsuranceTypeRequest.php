<?php

namespace App\Http\Requests\Listing;

use Illuminate\Validation\Rule;

/** "What type of insurance do you have?" (PLAN 6.2, D24): recreational or commercial. */
class InsuranceTypeRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return ['insurance_type' => ['required', 'string', Rule::in(['recreational', 'commercial'])]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['insurance_type.required' => 'Choose the type of insurance you have.'];
    }
}
