<?php

namespace App\Http\Requests\Listing;

use App\Models\Harbor;
use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Get started" on the List your boat start page (POST /list-your-boat, PLAN 6.1): where the boat is (one of our
 * Chicago harbors, or "other"), year, make (our list, or "Other" + a typed make), model and length. A customer or an
 * owner with a verified email (the route) — the admin adds house boats in Admin → Boats.
 */
class StartListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('list-boats');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $year = (int) now()->year;

        return [
            'harbor' => ['required', 'string', 'max:120', Rule::in([...Harbor::query()->forListings()->pluck('slug')->all(), 'other'])],
            'year' => ['required', 'integer', 'between:'.($year - 75).','.($year + 1)],
            'make' => ['required', 'string', Rule::in(config('listing.makes'))],
            'make_other' => ['nullable', 'required_if:make,Other', 'string', 'max:60', new PlainText],
            'model' => ['required', 'string', 'max:80', new PlainText],
            'length_ft' => ['required', 'integer', 'between:8,400'],
            'idempotency_key' => ['required', 'string', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'harbor.required' => 'Choose where your boat is kept.',
            'make_other.required_if' => 'Type the make of your boat.',
            'length_ft.between' => 'Enter a length between 8 and 400 feet.',
        ];
    }

    /** @return array{harbor: ?string, year: int, make: string, model: string, length_ft: int} */
    public function boat(): array
    {
        $make = $this->validated('make') === 'Other' ? trim((string) $this->validated('make_other')) : (string) $this->validated('make');

        return [
            'harbor' => $this->validated('harbor') === 'other' ? null : (string) $this->validated('harbor'),
            'year' => (int) $this->validated('year'),
            'make' => $make,
            'model' => trim((string) $this->validated('model')),
            'length_ft' => (int) $this->validated('length_ft'),
        ];
    }
}
