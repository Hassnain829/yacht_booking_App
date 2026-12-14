<?php

namespace App\Http\Requests\Admin;

use App\Enums\ContactStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Mark a contact message open, closed, spam or new (POST /admin/inbox/{message}/status, PLAN 9.1). */
class ContactStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-inbox');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(ContactStatus::class)->only([ContactStatus::New, ContactStatus::Open, ContactStatus::Closed, ContactStatus::Spam])]];
    }

    public function status(): ContactStatus
    {
        return ContactStatus::from((string) $this->validated('status'));
    }
}
