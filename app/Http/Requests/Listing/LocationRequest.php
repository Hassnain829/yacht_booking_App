<?php

namespace App\Http\Requests\Listing;

use App\Models\Harbor;
use App\Rules\PlainText;
use Illuminate\Validation\Rule;

/**
 * "Where is your boat?" (PLAN 6.2): the location type (9, like Boatsetter); for a marina type, one of our Chicago
 * harbors or another marina by name (+ slip / dock where the type has them); without one of our harbors, the
 * street address in Chicago-land (decision 6: no paid address lookup).
 */
class LocationRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        $fields = $this->typeFields();
        $marina = in_array('marina', $fields, true);
        $ourHarbor = $marina && $this->input('harbor') !== 'other' && is_string($this->input('harbor'));

        return [
            'type' => ['required', 'string', Rule::in(config('listing.location_types'))],
            'harbor' => [Rule::requiredIf($marina), 'nullable', 'string', 'max:120', Rule::in([...Harbor::query()->forListings()->pluck('slug')->all(), 'other'])],
            'marina' => [Rule::requiredIf($marina && $this->input('harbor') === 'other'), 'nullable', 'string', 'max:120', new PlainText],
            'slip' => ['nullable', 'string', 'max:30', new PlainText],
            'dock' => ['nullable', 'string', 'max:60', new PlainText],
            'street' => [Rule::requiredIf(! $ourHarbor), 'nullable', 'string', 'max:255', new PlainText],
            'city' => [Rule::requiredIf(! $ourHarbor), 'nullable', 'string', 'max:120', new PlainText],
            'state' => [Rule::requiredIf(! $ourHarbor), 'nullable', 'string', Rule::in(config('listing.states'))],
            'zip' => [Rule::requiredIf(! $ourHarbor), 'nullable', 'string', 'regex:/^\d{5}(-\d{4})?$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'harbor.required' => 'Choose your harbor or marina.',
            'marina.required' => 'Type the name of your marina.',
            'street.required' => 'Enter the street address.',
            'zip.regex' => 'Enter a 5-digit zip code.',
        ];
    }

    /** @return list<string> the marina fields of the chosen type */
    private function typeFields(): array
    {
        $type = $this->input('type');

        return is_string($type) ? (config('listing.location_fields')[$type] ?? []) : [];
    }

    /** @return array{type: string, harbor: ?string, marina: ?string, slip: ?string, dock: ?string, street: ?string, city: ?string, state: ?string, zip: ?string} */
    public function location(): array
    {
        return [
            'type' => (string) $this->validated('type'),
            'harbor' => $this->text('harbor'),
            'marina' => $this->text('marina'),
            'slip' => $this->text('slip'),
            'dock' => $this->text('dock'),
            'street' => $this->text('street'),
            'city' => $this->text('city'),
            'state' => $this->text('state'),
            'zip' => $this->text('zip'),
        ];
    }
}
