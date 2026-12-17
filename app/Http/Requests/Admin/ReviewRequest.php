<?php

namespace App\Http\Requests\Admin;

use App\Models\Review;
use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;

/** Add or edit a guest review (Admin → Website → Reviews, 10.C.2), shown on the home page's carousel. */
class ReviewRequest extends FormRequest
{
    /** Limits that keep a review card intact on the home carousel (three cards a row on a laptop). */
    public const NAME_MAX = 40;

    public const TRIP_MAX = 60;

    public const QUOTE_MAX = 280;

    public function authorize(): bool
    {
        $review = $this->route('review');

        return $review instanceof Review
            ? $this->user()->can('update', $review)
            : $this->user()->can('create', Review::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.self::NAME_MAX, new PlainText],
            'trip' => ['nullable', 'string', 'max:'.self::TRIP_MAX, new PlainText],
            'rating' => ['required', 'integer', 'between:1,5'],
            'quote' => ['required', 'string', 'min:20', 'max:'.self::QUOTE_MAX, new PlainText],
            'is_active' => ['required', 'boolean'],
            'sort' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.max' => 'Keep the name to '.self::NAME_MAX.' characters — e.g. “Daniel R.”.',
            'trip.max' => 'Keep the trip to '.self::TRIP_MAX.' characters — one line under the name.',
            'quote.min' => 'Write at least a sentence (20 characters).',
            'quote.max' => 'Keep the review to '.self::QUOTE_MAX.' characters so the card keeps its shape — shorten it, keeping the guest’s meaning.',
        ];
    }
}
