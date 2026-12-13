<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;

/** Days off entered by the team for a captain (8.1): whole Chicago days; CaptainAccountService checks the rest. */
class CaptainDaysOffRequest extends FormRequest
{
    protected $errorBag = 'daysOff';

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('captain'));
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
