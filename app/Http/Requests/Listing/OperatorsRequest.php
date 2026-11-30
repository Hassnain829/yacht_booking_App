<?php

namespace App\Http\Requests\Listing;

use Illuminate\Validation\Rule;

/**
 * "Captain, durations and fuel" (PLAN 6.3). Every trip is captained (D24): by our captain network or the owner's own
 * USCG-licensed captain — the renter never drives. The trip lengths offered come from our list.
 */
class OperatorsRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        $lengths = config('listing.durations');

        return [
            'captain' => ['required', 'string', Rule::in(['platform', 'owner'])],
            'fishing_charter' => ['required', 'string', Rule::in(['yes', 'no'])],
            'durations' => ['required', 'array', 'min:1', 'max:'.count($lengths)],
            'durations.*' => ['required', 'integer', 'distinct', Rule::in($lengths)],
            'fuel' => ['required', 'string', Rule::in(['renter', 'owner'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['durations.required' => 'Choose at least one trip length.', 'durations.min' => 'Choose at least one trip length.'];
    }

    public function captain(): string
    {
        return (string) $this->validated('captain');
    }

    public function fishing(): bool
    {
        return $this->validated('fishing_charter') === 'yes';
    }

    /** @return list<int> */
    public function durations(): array
    {
        return array_map('intval', $this->validated('durations'));
    }

    public function fuel(): string
    {
        return (string) $this->validated('fuel');
    }
}
