<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ChecksBots;
use Illuminate\Foundation\Http\FormRequest;

/** The footer's newsletter form (POST /newsletter, PLAN 9.2): an email, the honeypot, Turnstile when on. */
class NewsletterRequest extends FormRequest
{
    use ChecksBots;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:254', 'email:rfc', 'not_regex:/[\r\n]/'],
            self::HONEYPOT => ['nullable', 'string', 'max:200'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return $this->isBot() ? [] : [$this->turnstileCheck()];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.required' => 'Please enter a valid email address.', 'email.email' => 'Please enter a valid email address.'];
    }
}
