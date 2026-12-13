<?php

namespace App\Http\Requests\Captain;

use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;

/** Give a trip back (`POST /captain/trips/{booking}/release`, R12, 8.2): a reason for the team. */
class ReleaseTripRequest extends FormRequest
{
    protected $errorBag = 'release';

    public function authorize(): bool
    {
        return $this->user()?->can('access-captain-area') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:500', new PlainText]];
    }
}
