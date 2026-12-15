<?php

namespace App\Support;

use App\Models\PromoCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The promo bar at the top of the website (10.B.4): the promo code the admin put in it (Admin → Promo codes, one at
 * a time), with its message. It shows only while that code works — turned on, not in the Trash, inside its dates,
 * uses left — so it hides itself when the code ends. The dates are checked on every page; the rest is cached for a
 * few minutes and cleared whenever a code is saved (PromoCode's model events). A redemption counts up without model
 * events, so a code that just ran out leaves the bar within those minutes.
 */
final class PromoBar
{
    public const CACHE_KEY = 'promo-bar';

    private const CACHE_SECONDS = 300;

    /**
     * @return array{id: string, code: string, text: string}|null the bar to show now, or null
     */
    public function current(?CarbonImmutable $now = null): ?array
    {
        $bar = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn () => $this->load() ?? false);
        if (! is_array($bar)) {
            return null;
        }

        $now ??= CarbonImmutable::now();
        if (($bar['starts_at'] !== null && $now->lessThan(CarbonImmutable::parse($bar['starts_at'])))
            || ($bar['ends_at'] !== null && $now->greaterThan(CarbonImmutable::parse($bar['ends_at'])))) {
            return null;
        }

        return ['id' => $bar['id'], 'code' => $bar['code'], 'text' => $bar['text']];
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array{id: string, code: string, text: string, starts_at: ?string, ends_at: ?string}|null */
    private function load(): ?array
    {
        $promo = PromoCode::query()->where('in_promo_bar', true)->where('is_active', true)->orderByDesc('updated_at')->first();
        if ($promo === null || blank($promo->promo_bar_text)) {
            return null;
        }
        if ($promo->max_redemptions !== null && $promo->redemptions_count >= $promo->max_redemptions) {
            return null;
        }

        return [
            // Closing the bar is remembered for this id: a new message (or another code) shows it again.
            'id' => 'promo-'.$promo->ulid.'-'.substr(md5((string) $promo->promo_bar_text), 0, 8),
            'code' => $promo->code,
            'text' => (string) $promo->promo_bar_text,
            'starts_at' => $promo->starts_at?->toIso8601String(),
            'ends_at' => $promo->ends_at?->toIso8601String(),
        ];
    }
}
