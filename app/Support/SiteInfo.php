<?php

namespace App\Support;

use App\Services\SettingsService;

/**
 * The business details the website, the emails, receipts and calendar files show (10.C.1): what the admin saved in
 * Settings → Business details, read through SettingsService (cached). Read it with the `site()` helper:
 * `site()` = every detail, `site('phone')` = one. If the settings can't be read (a fresh install before migrating,
 * the database down while an error page renders), the first values in config/site.php are used, so a page never
 * fails because of its footer.
 */
class SiteInfo
{
    public const SOCIAL = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'youtube' => 'YouTube'];

    public function __construct(private SettingsService $settings) {}

    /**
     * @return array{name: string, domain: string, phone: string, phone_href: string, email: string, office: string, hours: string, opens: string, closes: string, tagline: string, social: array<string, string>}
     */
    public function all(): array
    {
        $first = config('site.business');
        $saved = rescue(fn () => $this->settings->all(), [], report: false);
        $value = fn (string $key, string $fallback): string => is_string($saved[$key] ?? null) ? $saved[$key] : $fallback;
        $phone = $value('business_phone', $first['phone']);

        return [
            'name' => $value('business_name', $first['name']),
            'domain' => $first['domain'],
            'phone' => $phone,
            'phone_href' => self::phoneHref($phone),
            'email' => $value('business_email', $first['email']),
            'office' => $value('business_office', $first['office']),
            'hours' => $value('business_hours', $first['hours']),
            'opens' => $value('business_opens', $first['opens']),
            'closes' => $value('business_closes', $first['closes']),
            'tagline' => $value('business_tagline', $first['tagline']),
            'social' => collect(self::SOCIAL)->mapWithKeys(fn (string $label, string $network) => [$network => $value('social_'.$network, '')])->all(),
        ];
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    /** A dialable `tel:` number: (312) 555-0148 → +13125550148 (US numbers without a country code get +1). */
    public static function phoneHref(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (str_starts_with(trim($phone), '+')) {
            return '+'.$digits;
        }

        return match (true) {
            strlen($digits) === 10 => '+1'.$digits,
            strlen($digits) === 11 && str_starts_with($digits, '1') => '+'.$digits,
            default => $digits,
        };
    }

    /** The account name in a social link, for "@name" labels: https://instagram.com/chicagoyachtbooking → chicagoyachtbooking. */
    public static function handle(string $url): string
    {
        return trim(explode('/', trim((string) parse_url($url, PHP_URL_PATH), '/'))[0] ?? '', '@');
    }
}
