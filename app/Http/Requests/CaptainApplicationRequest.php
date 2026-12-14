<?php

namespace App\Http\Requests;

use App\Http\Requests\Captain\Concerns\LicenseRules;
use App\Http\Requests\Concerns\ChecksBots;
use App\Rules\SafeUpload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Apply as a captain (`POST /captains/apply`, PLAN §7.8, 8.1): a signed-in, verified customer (`apply-as-captain`).
 * Their name and email come from the account; the role and status are set by the system, never from the request.
 */
class CaptainApplicationRequest extends FormRequest
{
    use ChecksBots, LicenseRules;

    public function authorize(): bool
    {
        return $this->user()?->can('apply-as-captain') === true;
    }

    protected function prepareForValidation(): void
    {
        $this->prepareLanguages();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->profileRules() + $this->licenseRules(numberRequired: true) + [
            'license_document' => ['required', SafeUpload::document()],
            'photo' => ['nullable', SafeUpload::image(minWidth: 300, minHeight: 300)],
            'confirm' => ['accepted'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkSixPack($validator), $this->turnstileCheck()]; // Turnstile when on (D32)
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->licenseMessages() + ['confirm.accepted' => 'Please confirm that your license details are true.'];
    }
}
