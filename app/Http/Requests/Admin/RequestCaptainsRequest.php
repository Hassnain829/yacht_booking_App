<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Request captains" on a booking (8.2): all eligible captains or the chosen ones, and how long the offer stays open
 * (hours; never past the trip start). Only ulids of captains outside the Trash are accepted.
 */
class RequestCaptainsRequest extends FormRequest
{
    protected $errorBag = 'captains';

    public function authorize(): bool
    {
        return $this->user()->can('assign-captains');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'who' => ['required', Rule::in(['all', 'selected'])],
            'captains' => ['nullable', 'required_if:who,selected', 'array', 'max:100'],
            'captains.*' => ['string', 'size:26', 'distinct', Rule::exists('captains', 'ulid')->whereNull('deleted_at')],
            'hours' => ['required', 'integer', 'between:1,168'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['captains.required_if' => 'Choose at least one captain, or send it to all eligible captains.'];
    }

    /** @return list<string>|null null = every eligible captain */
    public function captainUlids(): ?array
    {
        return $this->validated('who') === 'all' ? null : array_values($this->validated('captains') ?? []);
    }
}
