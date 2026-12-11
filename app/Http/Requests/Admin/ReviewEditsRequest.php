<?php

namespace App\Http\Requests\Admin;

use App\Models\Boat;
use Illuminate\Support\Facades\Gate;

/** Approve a live owner boat's waiting edits (PLAN 6.6): the reason and password of every sensitive action. */
class ReviewEditsRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        $boat = $this->route('boat');
        Gate::authorize('reviewListing', $boat instanceof Boat ? $boat : abort(404));

        return true;
    }
}
