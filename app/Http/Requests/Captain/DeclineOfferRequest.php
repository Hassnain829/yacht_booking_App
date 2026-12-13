<?php

namespace App\Http\Requests\Captain;

use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;

/** Decline a trip offer (`POST /captain/offers/{offer}/decline`, 8.2), with an optional reason for the team. */
class DeclineOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-captain-area') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:300', new PlainText]];
    }
}
