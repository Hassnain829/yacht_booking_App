<?php

namespace App\Http\Requests\Owner;

/** Remove one of the boat's own add-ons (PLAN 6.5); it must belong to this boat (else 404). */
class RemoveAddonRequest extends ManageBoatRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
