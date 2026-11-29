<?php

namespace App\Http\Requests\Listing;

use App\Enums\AmenityGroup;
use Illuminate\Validation\Rule;

/** Features, extras and navigation: amenities of those three groups, by their public id (PLAN 6.2). */
class FeaturesRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return [
            'amenities' => ['present', 'array', 'max:100'],
            'amenities.*' => ['string', 'size:26', 'distinct', Rule::exists('amenities', 'ulid')->whereIn('group', [AmenityGroup::Feature->value, AmenityGroup::Extra->value, AmenityGroup::Navigation->value])],
        ];
    }

    /** @return list<string> */
    public function amenities(): array
    {
        return array_values($this->validated('amenities') ?? []);
    }
}
