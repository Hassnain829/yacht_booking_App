<?php

namespace App\Http\Requests\Concerns;

use App\Services\Turnstile;
use Illuminate\Validation\Validator;

/**
 * The public forms' bot checks (Phase 9, D32): Turnstile (when on) as an `after()` check on the `turnstile` key, and
 * the honeypot field `website` — humans never see it, so a filled one marks the request as a bot (the caller decides
 * what to do: the contact form stores it as spam, quietly).
 */
trait ChecksBots
{
    public const HONEYPOT = 'website';

    protected function turnstileCheck(): callable
    {
        return function (Validator $validator): void {
            if (! app(Turnstile::class)->passes($this->input(Turnstile::FIELD), $this->ip())) {
                $validator->errors()->add('turnstile', 'Please confirm you are not a robot, then try again.');
            }
        };
    }

    public function isBot(): bool
    {
        return filled($this->input(self::HONEYPOT));
    }
}
