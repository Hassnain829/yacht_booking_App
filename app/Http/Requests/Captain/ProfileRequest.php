<?php

namespace App\Http\Requests\Captain;

use App\Http\Requests\Captain\Concerns\LicenseRules;
use App\Rules\SafeUpload;
use Illuminate\Foundation\Http\FormRequest;

/** The captain's own profile text and photo (`PUT /captain/profile`, 8.1): applied at once. */
class ProfileRequest extends FormRequest
{
    use LicenseRules;

    public function authorize(): bool
    {
        return $this->user()?->can('access-captain-area') === true;
    }

    protected function prepareForValidation(): void
    {
        $this->prepareLanguages();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->profileRules() + [
            'photo' => ['nullable', SafeUpload::image(minWidth: 300, minHeight: 300)],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->licenseMessages();
    }
}
