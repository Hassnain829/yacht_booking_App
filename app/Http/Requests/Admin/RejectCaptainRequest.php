<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;

/** Reject a captain's application (8.1): a reason + the password, and a message the captain is emailed. */
class RejectCaptainRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('captain'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + ['note' => ['required', 'string', 'min:10', 'max:500', new PlainText]];
    }
}
