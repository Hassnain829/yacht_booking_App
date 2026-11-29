<?php

namespace App\Http\Requests\Listing;

/** The owner moved on in the wizard without changing anything (the intro): only where they are now (PLAN 6.2). */
class ProgressRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return [];
    }
}
