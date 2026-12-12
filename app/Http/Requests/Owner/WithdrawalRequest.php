<?php

namespace App\Http\Requests\Owner;

use App\Http\Requests\Admin\SensitiveActionRequest;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

/**
 * The owner asks for a withdrawal (POST /owner/payouts, PLAN §7.6, 7.5, D26). Money leaves the platform, so a stolen
 * session must not be enough: the route needs two-factor login, the password is asked again unless it was confirmed
 * in the last 3 hours (the same window and session key as `password.confirm`), and **a fresh code from the
 * authenticator app is asked every time** (a code can't be used twice; 5 wrong codes lock withdrawals for 15
 * minutes). Only the amount is taken from the request — where the money goes is the owner's payout account.
 * WithdrawalService checks the balance, the minimum, paused payouts and an open withdrawal.
 */
class WithdrawalRequest extends FormRequest
{
    public const CODE_ATTEMPTS = 5;

    public const CODE_LOCK_SECONDS = 900;

    public function authorize(): bool
    {
        return $this->user()?->can('request-withdrawal') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:1000000'],
            'password' => [Rule::requiredIf(SensitiveActionRequest::needsPassword()), 'nullable', 'string', 'max:128', 'current_password:web'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.required' => 'Enter the amount to withdraw.',
            'amount.numeric' => 'Enter an amount like 250 or 250.50.',
            'amount.decimal' => 'Enter an amount like 250 or 250.50.',
            'amount.min' => 'Enter an amount like 250 or 250.50.',
            'amount.max' => 'That amount is too large.',
            'password.required' => 'Please enter your password to confirm.',
            'password.current_password' => 'That password is not correct.',
            'code.required' => 'Enter the 6-digit code from your authenticator app.',
            'code.regex' => 'Enter the 6-digit code from your authenticator app.',
        ];
    }

    /**
     * The two-factor code, checked only when everything else is valid (so a typo elsewhere doesn't use it up).
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $user = $this->user();
            $key = 'withdrawal-code:'.$user->getKey();
            if (RateLimiter::tooManyAttempts($key, self::CODE_ATTEMPTS)) {
                $validator->errors()->add('code', 'Too many wrong codes. Please try again in '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' minutes.');

                return;
            }
            $secret = $user->two_factor_secret ? Fortify::currentEncrypter()->decrypt($user->two_factor_secret) : null;
            if (! is_string($secret) || ! app(TwoFactorAuthenticationProvider::class)->verify($secret, (string) $this->input('code'))) {
                RateLimiter::hit($key, self::CODE_LOCK_SECONDS);
                $validator->errors()->add('code', 'That code is not correct. Enter the current 6-digit code from your authenticator app.');

                return;
            }
            RateLimiter::clear($key);
        }];
    }

    public function amountCents(): int
    {
        return (int) Money::toCents($this->validated('amount'));
    }

    protected function passedValidation(): void
    {
        if (filled($this->input('password'))) {
            $this->session()->passwordConfirmed();
        }
    }
}
