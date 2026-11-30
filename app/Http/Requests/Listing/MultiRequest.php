<?php

namespace App\Http\Requests\Listing;

use App\Support\Listing\ListingOptions;
use Illuminate\Validation\Rule;

/** "Multiple bookings in one day?" (PLAN 6.3): yes / no, and with yes the time needed between two trips. */
class MultiRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return [
            'allow' => ['required', 'string', Rule::in(['yes', 'no'])],
            'buffer' => ['nullable', 'required_if:allow,yes', 'string', Rule::in(ListingOptions::keys('buffers'))],
        ];
    }

    public function allow(): bool
    {
        return $this->validated('allow') === 'yes';
    }

    public function buffer(): ?string
    {
        return $this->allow() ? (string) $this->validated('buffer') : null;
    }
}
