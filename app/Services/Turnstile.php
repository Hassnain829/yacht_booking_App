<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cloudflare Turnstile (PLAN §8.2, Phase 9, D32) — the bot check on the public forms (contact, newsletter, sign-up,
 * captain application). On only when both keys are set; the server always asks Cloudflare about the token (the
 * browser's word is never enough). If Cloudflare can't be reached the check fails closed: the guest is asked to try
 * again — the honeypot and the rate limits still stand either way.
 */
class Turnstile
{
    public const FIELD = 'cf-turnstile-response';

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function enabled(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    public function siteKey(): ?string
    {
        return $this->enabled() ? (string) config('services.turnstile.site_key') : null;
    }

    /** True when off, or when Cloudflare says the token is good (one use, this visitor). */
    public function passes(mixed $token, ?string $ip): bool
    {
        if (! $this->enabled()) {
            return true;
        }
        if (! is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }
        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, array_filter([
                'secret' => (string) config('services.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]));

            return $response->successful() && $response->json('success') === true;
        } catch (Throwable $e) {
            Log::warning('Turnstile could not be reached: '.$e->getMessage());

            return false;
        }
    }
}
