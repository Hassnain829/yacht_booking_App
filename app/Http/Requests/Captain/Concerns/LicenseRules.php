<?php

namespace App\Http\Requests\Captain\Concerns;

use App\Enums\LicenseType;
use App\Rules\PlainText;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The license and profile fields a captain types (8.1): the same limits as the admin's captain form
 * (CaptainRequest). An OUPV ("six-pack") license carries at most 6 guests; the license must not be expired.
 */
trait LicenseRules
{
    /** "English, Spanish" → ['English', 'Spanish'] (into `languages`). */
    protected function prepareLanguages(): void
    {
        $languages = is_string($this->input('languages_text')) ? preg_split('/\s*,\s*/', trim($this->input('languages_text'))) : [];
        $this->merge(['languages' => array_values(array_filter($languages ?: [], fn (string $language) => $language !== ''))]);
    }

    /** @return array<string, mixed> */
    protected function licenseRules(bool $numberRequired): array
    {
        return [
            'license_type' => ['required', Rule::enum(LicenseType::class)],
            'license_number' => [$numberRequired ? 'required' : 'nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\- ]+$/'],
            'license_expires_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+11 years'],
            'max_passengers_licensed' => ['required', 'integer', 'between:1,150'],
        ];
    }

    /** @return array<string, mixed> */
    protected function profileRules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+().\-\s]{7,30}$/'],
            'bio' => ['nullable', 'string', 'max:2000', new PlainText],
            'years_experience' => ['nullable', 'integer', 'between:0,70'],
            'languages_text' => ['nullable', 'string', 'max:200'],
            'languages' => ['array', 'max:8'],
            'languages.*' => ['string', 'max:30', 'distinct:ignore_case', new PlainText],
        ];
    }

    protected function checkSixPack(Validator $validator): void
    {
        if ($this->input('license_type') === LicenseType::Oupv->value && (int) $this->input('max_passengers_licensed') > 6) {
            $validator->errors()->add('max_passengers_licensed', 'An OUPV (six-pack) license allows at most 6 passengers.');
        }
    }

    /** @return array<string, string> */
    protected function licenseMessages(): array
    {
        return [
            'phone.regex' => 'Use digits, spaces and + ( ) - only.',
            'license_number.regex' => 'Use letters, numbers, spaces and dashes only.',
            'license_expires_on.after_or_equal' => 'This license has expired. Renew it first.',
        ];
    }

    /** Field names as the forms call them ("The guests allowed field is required."). @return array<string, string> */
    public function attributes(): array
    {
        return [
            'license_type' => 'license type',
            'license_number' => 'license number',
            'license_expires_on' => 'expiry date',
            'max_passengers_licensed' => 'guests allowed',
            'license_document' => 'license document',
            'years_experience' => 'years of experience',
            'languages_text' => 'languages',
            'languages.*' => 'language',
        ];
    }

    /** @return array{license_type: string, license_number: ?string, license_expires_on: string, max_passengers_licensed: int} */
    public function license(): array
    {
        return [
            'license_type' => (string) $this->validated('license_type'),
            'license_number' => $this->validated('license_number'),
            'license_expires_on' => (string) $this->validated('license_expires_on'),
            'max_passengers_licensed' => (int) $this->validated('max_passengers_licensed'),
        ];
    }

    /** @return array{phone: string, bio: ?string, years_experience: ?int, languages: list<string>} */
    public function profile(): array
    {
        $years = $this->validated('years_experience');

        return [
            'phone' => trim((string) $this->validated('phone')),
            'bio' => filled($this->validated('bio')) ? trim((string) $this->validated('bio')) : null,
            'years_experience' => $years === null ? null : (int) $years,
            'languages' => array_values($this->validated('languages') ?? []),
        ];
    }
}
