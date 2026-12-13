<?php

namespace App\Http\Requests;

use App\Actions\Fortify\PasswordValidationRules;
use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Accept a captain invite (`POST /captain/invite/{captain}`, signed link, 8.1). A new login needs a name and a
 * password; a signed-in customer with the invited email only confirms. The email is the profile's, never the request's.
 */
class CaptainInviteRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return true; // the `signed` middleware checked the link; CaptainAccountService checks it is the latest invite
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->user() !== null) {
            return ['terms' => ['accepted']];
        }

        return [
            'first_name' => ['required', 'string', 'max:60', new PlainText],
            'last_name' => ['required', 'string', 'max:60', new PlainText],
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['terms.accepted' => 'Please accept the Terms of Service and Privacy Policy.'];
    }
}
