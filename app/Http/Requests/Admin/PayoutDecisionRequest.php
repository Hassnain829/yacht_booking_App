<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;

/**
 * Hold or reject a withdrawal (PLAN 7.5): the note the owner reads (emailed and shown on their payouts page), a
 * reason for the audit log and the password.
 */
class PayoutDecisionRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approve-payouts');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'note' => ['required', 'string', 'min:10', 'max:500', new PlainText],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'note.required' => 'Write what the owner is told.',
            'note.min' => 'Please write a little more (at least 10 characters).',
        ];
    }

    public function note(): string
    {
        return trim((string) $this->validated('note'));
    }
}
