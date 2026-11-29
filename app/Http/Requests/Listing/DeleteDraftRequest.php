<?php

namespace App\Http\Requests\Listing;

use App\Enums\BoatStatus;
use App\Models\Boat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** "Delete listing" in My boats (PLAN 6.1): only the owner's own unfinished draft — anything else is a 404. */
class DeleteDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $boat = $this->route('boat');
        Gate::authorize('editListing', $boat instanceof Boat ? $boat : abort(404));
        abort_unless($boat->status === BoatStatus::Draft, 404);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
