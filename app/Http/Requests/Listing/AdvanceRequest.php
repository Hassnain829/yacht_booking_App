<?php

namespace App\Http\Requests\Listing;

use App\Support\Listing\ListingOptions;
use Illuminate\Validation\Rule;

/** "Select your advance notice" (PLAN 6.3): one of the listed notices (1 hour … 7 days). */
class AdvanceRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return ['advance_notice' => ['required', 'string', Rule::in(ListingOptions::keys('advance_notice'))]];
    }

    public function notice(): string
    {
        return (string) $this->validated('advance_notice');
    }
}
