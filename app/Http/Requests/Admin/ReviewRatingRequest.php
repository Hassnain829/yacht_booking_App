<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;

/** The overall guest rating on the home and About pages (Admin → Website → Reviews, 10.C.2), saved in Settings. */
class ReviewRatingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-content');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'numeric', 'decimal:0,1', 'between:1,5'],
            'rating_count' => ['nullable', 'string', 'max:20', 'regex:/^[0-9][0-9,]*(\.[0-9])?[KkMm]?\+?$/', new PlainText],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.decimal' => 'Use one decimal at most, e.g. 4.9.',
            'rating_count.regex' => 'A number like 1,200+ or 2K+.',
        ];
    }

    /** @return array{rating_tenths: int, rating_count: string} */
    public function values(): array
    {
        return [
            'rating_tenths' => (int) round(((float) $this->validated('rating')) * 10),
            'rating_count' => (string) ($this->validated('rating_count') ?? ''),
        ];
    }
}
