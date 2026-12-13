<?php

namespace App\Http\Requests\Captain;

use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;

/** Days off (`POST /captain/availability`, 8.1): whole Chicago days, first to last; CaptainAccountService checks the rest. */
class DaysOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-captain-area') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'first_day' => ['required', 'date_format:Y-m-d'],
            'last_day' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:120', new PlainText],
        ];
    }
}
