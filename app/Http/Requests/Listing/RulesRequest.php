<?php

namespace App\Http\Requests\Listing;

use Illuminate\Validation\Rule;

/** "What is allowed on your boat?" — the allowed items from our list; the rest is not allowed (PLAN 6.2). */
class RulesRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return [
            'allowed' => ['present', 'array', 'max:'.count(config('listing.rules'))],
            'allowed.*' => ['string', 'distinct', Rule::in(config('listing.rules'))],
        ];
    }

    /** @return list<string> */
    public function allowed(): array
    {
        return array_values($this->validated('allowed') ?? []);
    }
}
