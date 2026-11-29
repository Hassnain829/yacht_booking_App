<?php

namespace App\Http\Requests\Listing;

/** Make a photo the cover (PLAN 6.2): the owner's own editable listing; the photo must be its own (the controller). */
class PhotoCoverRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return [];
    }
}
