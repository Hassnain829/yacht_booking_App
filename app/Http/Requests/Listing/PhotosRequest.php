<?php

namespace App\Http\Requests\Listing;

use App\Rules\SafeUpload;

/** Upload up to 10 photos at once to the owner's listing (PLAN 6.2; MediaService re-encodes them). */
class PhotosRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return [
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'photos.*' => ['required', SafeUpload::image(maxKb: (int) config('listing.rules_engine.max_photo_mb') * 1024)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['photos.required' => 'Choose at least one photo.', 'photos.max' => 'Upload at most 10 photos at a time.'];
    }
}
