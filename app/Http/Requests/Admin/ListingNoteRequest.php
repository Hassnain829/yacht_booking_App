<?php

namespace App\Http\Requests\Admin;

use App\Models\Boat;
use App\Rules\PlainText;
use Illuminate\Support\Facades\Gate;

/**
 * Request changes on / reject an owner listing (PLAN 6.4): the note the owner reads (on My boats and in the email),
 * plus the reason and password of every sensitive action (the reason stays in the audit log).
 */
class ListingNoteRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        $boat = $this->route('boat');
        Gate::authorize('reviewListing', $boat instanceof Boat ? $boat : abort(404));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + ['note' => ['required', 'string', 'min:10', 'max:2000', new PlainText]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + ['note.required' => 'Write what the owner should know.', 'note.min' => 'Please write a little more for the owner (at least 10 characters).'];
    }

    public function note(): string
    {
        return trim((string) $this->validated('note'));
    }
}
