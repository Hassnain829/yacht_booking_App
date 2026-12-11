<?php

namespace App\Http\Requests\Owner;

/** Unblock one of the owner's blocked days (PLAN 6.5); the block must belong to this boat (else 404). */
class BoatUnblockRequest extends ManageBoatRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
