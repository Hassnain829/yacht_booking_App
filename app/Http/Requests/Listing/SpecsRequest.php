<?php

namespace App\Http\Requests\Listing;

use App\Rules\PlainText;
use Illuminate\Validation\Rule;

/**
 * "Boat specifications" (PLAN 6.2): registration / HIN (letters and digits, no spaces), year, make (our list, or
 * Other + typed), model, type (power / sail) with its own categories, length, engine and capacity.
 */
class SpecsRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        $year = (int) now()->year;
        $type = $this->input('type') === 'sail' ? 'Sail' : 'Power';

        return [
            'registration' => ['nullable', 'string', 'max:17', 'regex:/^[A-Za-z0-9]{6,17}$/'],
            'year' => ['required', 'integer', 'between:'.($year - 80).','.($year + 1)],
            'make' => ['required', 'string', Rule::in(config('listing.makes'))],
            'make_other' => ['nullable', 'required_if:make,Other', 'string', 'max:60', new PlainText],
            'model' => ['required', 'string', 'max:80', new PlainText],
            'type' => ['required', 'string', Rule::in(['power', 'sail'])],
            'length' => ['required', 'integer', 'between:8,400'],
            'category' => ['required', 'string', Rule::in(config('listing.categories_by_type')[$type])],
            'engines' => ['nullable', 'integer', 'between:0,6'],
            'horsepower' => ['nullable', 'integer', 'between:0,20000'],
            'engine_year' => ['nullable', 'integer', 'between:'.($year - 80).','.($year + 1)],
            'engine_type' => ['nullable', 'string', Rule::in(config('listing.engine_types'))],
            'staterooms' => ['nullable', 'integer', 'between:0,30'],
            'sleeps' => ['nullable', 'integer', 'between:0,60'],
            'beds' => ['nullable', 'integer', 'between:0,60'],
            'passengers' => ['required', 'integer', 'between:1,150'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'registration.regex' => 'Enter it without spaces, e.g. IL1234AB or a 12-character HIN.',
            'make_other.required_if' => 'Type the make of your boat.',
            'category.in' => 'Choose a category for this type of boat.',
        ];
    }

    /** @return array{registration: ?string, year: int, make: string, model: string, type: string, length: int, category: string, engines: ?int, horsepower: ?int, engine_year: ?int, engine_type: ?string, staterooms: ?int, sleeps: ?int, beds: ?int, passengers: int} */
    public function specs(): array
    {
        $registration = $this->text('registration');

        return [
            'registration' => $registration === null ? null : strtoupper($registration),
            'year' => (int) $this->validated('year'),
            'make' => $this->validated('make') === 'Other' ? (string) $this->text('make_other') : (string) $this->validated('make'),
            'model' => (string) $this->text('model'),
            'type' => (string) $this->validated('type'),
            'length' => (int) $this->validated('length'),
            'category' => (string) $this->validated('category'),
            'engines' => $this->number('engines'),
            'horsepower' => $this->number('horsepower'),
            'engine_year' => $this->number('engine_year'),
            'engine_type' => $this->text('engine_type'),
            'staterooms' => $this->number('staterooms'),
            'sleeps' => $this->number('sleeps'),
            'beds' => $this->number('beds'),
            'passengers' => (int) $this->validated('passengers'),
        ];
    }
}
