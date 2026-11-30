<?php

namespace App\Http\Requests\Listing;

use App\Rules\SafeUpload;

/**
 * The certificate of insurance (PLAN 6.3, D24): one PDF, JPG or PNG up to 10 MB, checked by its content
 * (SafeUpload); it goes to the private disk and only the owner and the admin can open it.
 */
class CertificateRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return ['certificate' => ['required', 'file', SafeUpload::document(maxKb: 10 * 1024)]];
    }
}
