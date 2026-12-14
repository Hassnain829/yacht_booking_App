<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;

/** The team's reply to a contact message (POST /admin/inbox/{message}/reply, PLAN 9.1): plain text, emailed. */
class ContactReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-inbox');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'min:2', 'max:5000', new PlainText]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['body.required' => 'Write your reply.'];
    }

    public function body(): string
    {
        return trim((string) $this->validated('body'));
    }
}
