<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ChecksBots;
use App\Rules\PlainText;
use App\Services\ContactService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The contact form (POST /contact, PLAN §8.2, 9.1): anyone may send it (rate-limited per visitor, Turnstile when on,
 * the honeypot). Plain text only, every field with a maximum; the experience must be one on the site.
 */
class ContactRequest extends FormRequest
{
    use ChecksBots;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $oneLine = 'not_regex:/[\r\n]/';

        return [
            'name' => ['required', 'string', 'min:2', 'max:100', $oneLine, new PlainText],
            'email' => ['required', 'string', 'max:254', 'email:rfc', $oneLine],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 ()+.\-]{7,30}$/'],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:'.now()->addYears(2)->toDateString()],
            'guests' => ['nullable', 'string', Rule::in(array_keys(ContactService::GUEST_RANGES))],
            'experience' => ['nullable', 'string', 'max:120', Rule::exists('experiences', 'slug')->whereNull('deleted_at')->where('is_active', true)],
            'message' => ['required', 'string', 'min:10', 'max:2000', new PlainText],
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
        return [
            'name.required' => 'Please enter your name',
            'email.required' => 'Please enter a valid email',
            'email.email' => 'Please enter a valid email',
            'phone.regex' => 'Please enter a valid phone number',
            'date.after_or_equal' => 'Choose a date from today on',
            'message.required' => 'Please add a short message',
            'message.min' => 'Please add a little more (at least 10 characters)',
        ];
    }

    /** @return array{name: string, email: string, phone: ?string, date: ?string, guests: ?string, experience: ?string, message: string} */
    public function fields(): array
    {
        $v = $this->validated();

        return [
            'name' => trim((string) $v['name']),
            'email' => trim((string) $v['email']),
            'phone' => filled($v['phone'] ?? null) ? trim((string) $v['phone']) : null,
            'date' => $v['date'] ?? null,
            'guests' => $v['guests'] ?? null,
            'experience' => $v['experience'] ?? null,
            'message' => trim((string) $v['message']),
        ];
    }
}
