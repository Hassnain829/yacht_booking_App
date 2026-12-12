<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Models\User;
use App\Rules\PlainText;
use Illuminate\Validation\Rule;

/**
 * Pause or resume an owner's payouts (POST /admin/payouts/pause, PLAN §7.6, 7.5): the owner (an owner account), pause
 * or resume, the note the owner reads when pausing, a reason for the audit log and the password.
 */
class PauseOwnerPayoutsRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approve-payouts');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'owner' => ['required', 'string', 'size:26', Rule::exists('users', 'ulid')->where('role', Role::Owner->value)->whereNull('deleted_at')],
            'paused' => ['required', 'boolean'],
            'note' => [Rule::excludeIf(! $this->boolean('paused')), 'required', 'string', 'min:10', 'max:500', new PlainText],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'owner.required' => 'Choose an owner.',
            'owner.exists' => 'Choose an owner.',
            'note.required' => 'Write what the owner is told (it is emailed to them).',
            'note.min' => 'Please write a little more (at least 10 characters).',
        ];
    }

    public function owner(): User
    {
        return User::query()->where('ulid', $this->validated('owner'))->firstOrFail();
    }

    public function paused(): bool
    {
        return (bool) $this->validated('paused');
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return is_string($note) ? trim($note) : null;
    }
}
