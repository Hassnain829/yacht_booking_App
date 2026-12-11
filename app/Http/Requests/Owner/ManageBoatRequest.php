<?php

namespace App\Http\Requests\Owner;

use App\Models\Boat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** A form in Manage a boat (PLAN 6.5): the owner's own live boat only — anyone else's is a 404 (BoatPolicy::manageListing). */
abstract class ManageBoatRequest extends FormRequest
{
    public function authorize(): bool
    {
        $boat = $this->route('boat');
        Gate::authorize('manageListing', $boat instanceof Boat ? $boat : abort(404));

        return true;
    }

    public function boat(): Boat
    {
        return $this->route('boat');
    }
}
