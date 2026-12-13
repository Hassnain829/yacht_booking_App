<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;
use Illuminate\Validation\Rule;

/** Approve or decline a captain's license changes (8.1): a reason + the password; a declined change tells the captain why. */
class ReviewCaptainLicenseRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('captain'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'decision' => ['required', Rule::in(['approve', 'decline'])],
            'note' => ['nullable', 'required_if:decision,decline', 'string', 'min:10', 'max:500', new PlainText],
        ];
    }
}
