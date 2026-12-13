<?php

namespace App\Http\Requests\Captain;

use App\Http\Requests\Captain\Concerns\LicenseRules;
use App\Rules\SafeUpload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * New license details from the captain (`POST /captain/profile/license`, 8.1). After approval they wait for the team;
 * a new number needs the license document with it.
 */
class LicenseRequest extends FormRequest
{
    use LicenseRules;

    protected $errorBag = 'license';

    public function authorize(): bool
    {
        return $this->user()?->can('access-captain-area') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->licenseRules(numberRequired: false) + [
            'license_document' => ['nullable', 'required_with:license_number', SafeUpload::document()],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkSixPack($validator)];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->licenseMessages() + ['license_document.required_with' => 'Add a photo or PDF of the new license.'];
    }
}
