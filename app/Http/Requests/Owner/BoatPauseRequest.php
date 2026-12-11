<?php

namespace App\Http\Requests\Owner;

use Illuminate\Validation\Rule;

/** Pause the boat (off the site for a while) or put it back (PLAN 6.5). */
class BoatPauseRequest extends ManageBoatRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['action' => ['required', 'string', Rule::in(['pause', 'unpause'])]];
    }

    public function pausing(): bool
    {
        return $this->validated('action') === 'pause';
    }
}
