<?php

namespace App\Http\Requests\Listing;

/** Remove a photo (PLAN 6.2): the owner's own editable listing; the photo must be its own (the controller). */
class PhotoRemoveRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return [];
    }
}
