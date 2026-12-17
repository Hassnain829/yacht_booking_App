<?php

use App\Support\Money;
use App\Support\SiteInfo;

if (! function_exists('money')) {
    /**
     * Format integer cents for display, e.g. {{ money($yacht->hourly_rate_cents) }} → "$450".
     *
     * @param  'auto'|'always'|'never'  $cents
     */
    function money(int $amountCents, string $cents = 'auto'): string
    {
        return Money::format($amountCents, $cents);
    }
}

if (! function_exists('site')) {
    /**
     * The business details from Settings → Business details (10.C.1): site() = all of them, site('phone') = one.
     * Keys: name, domain, phone, phone_href, email, office, hours, opens, closes, tagline, social.
     */
    function site(?string $key = null): mixed
    {
        $info = app(SiteInfo::class);

        return $key === null ? $info->all() : $info->get($key);
    }
}
