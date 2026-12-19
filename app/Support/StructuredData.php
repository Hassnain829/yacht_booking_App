<?php

namespace App\Support;

use App\Services\PublicCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;
use Illuminate\Support\Str;

/**
 * schema.org data for search engines (10.D), printed by <x-json-ld> as JSON-LD: the business (LocalBusiness + WebSite)
 * on the home and contact pages, each boat as a Product with its hourly Offer and a breadcrumb, and the questions
 * shown on a page as an FAQPage. Everything comes from what the page itself shows (Settings → Business details, the
 * public catalog, the FAQs) — never a claim the page doesn't make.
 *
 * No star ratings: Google doesn't accept a business's ratings of itself (the overall rating is set in the admin),
 * and a boat's rating is the admin's number, not verified reviews.
 */
final class StructuredData
{
    private const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function __construct(private PublicCatalog $catalog, private Seo $seo) {}

    /**
     * The home page: the website and the business, plus its questions.
     *
     * @param  Collection<int, Fluent>  $faqs
     * @return array<string, mixed>
     */
    public function home(Collection $faqs): array
    {
        return self::graph([$this->website(), $this->business(), $this->faqPage($faqs)]);
    }

    /**
     * The contact page: the business (how to reach it) and its quick answers.
     *
     * @param  Collection<int, Fluent>  $faqs
     * @return array<string, mixed>
     */
    public function contact(Collection $faqs): array
    {
        return self::graph([$this->business(), $this->faqPage($faqs)]);
    }

    /**
     * A boat's page: the boat as a Product with its weekday hourly rate (shown on the page), and the breadcrumb.
     *
     * @return array<string, mixed>
     */
    public function boat(Fluent $yacht): array
    {
        $url = route('yachts.show', $yacht->slug);
        $images = array_values(array_filter((array) $yacht->gallery, fn ($path) => $path !== PublicCatalog::PLACEHOLDER));
        $price = number_format(((int) $yacht->hourly_rate_cents) / 100, 2, '.', '');

        $product = array_filter([
            '@type' => 'Product',
            '@id' => $url.'#boat',
            'name' => (string) $yacht->title,
            'description' => Str::limit(trim((string) ($yacht->short ?: $yacht->description)), 500),
            'url' => $url,
            'image' => array_map(fn (string $path) => asset($path), array_slice($images, 0, 6)),
            'category' => 'Yacht charter',
            'additionalProperty' => array_values(array_filter([
                $yacht->length_ft ? ['@type' => 'PropertyValue', 'name' => 'Length', 'value' => (int) $yacht->length_ft, 'unitCode' => 'FOT'] : null,
                $yacht->max_guests ? ['@type' => 'PropertyValue', 'name' => 'Guests', 'value' => (int) $yacht->max_guests] : null,
                $yacht->harbor ? ['@type' => 'PropertyValue', 'name' => 'Harbor', 'value' => (string) $yacht->harbor['name']] : null,
            ])),
            'offers' => [
                '@type' => 'Offer',
                'url' => $url,
                'price' => $price,
                'priceCurrency' => 'USD',
                'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => $price, 'priceCurrency' => 'USD', 'unitCode' => 'HUR', 'unitText' => 'hour'],
                'description' => 'Monday – Thursday charter rate per hour; the captain, fees and taxes are shown before you pay.',
                'availability' => $yacht->booking_enabled ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'seller' => ['@type' => 'Organization', 'name' => (string) site('name'), 'url' => url('/')],
            ],
        ], fn ($value) => $value !== [] && $value !== '');

        return self::graph([$product, $this->breadcrumbs([
            [(string) site('name'), route('home')],
            ['Yachts', route('yachts.index')],
            [(string) $yacht->title, $url],
        ])]);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $items  [name, url], the home page first
     * @return array<string, mixed>
     */
    public function breadcrumbs(array $items): array
    {
        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $item, int $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $item[0], 'item' => $item[1]], $items, array_keys($items)),
        ];
    }

    /** @return array<string, mixed> */
    public function business(): array
    {
        $info = site();
        $rates = $this->catalog->yachts()->pluck('hourly_rate_cents')->map(fn ($cents) => (int) $cents)->filter()->sort()->values();
        $hours = preg_match('/^\d{2}:\d{2}$/', $info['opens']) && preg_match('/^\d{2}:\d{2}$/', $info['closes']);

        return array_filter([
            '@type' => 'LocalBusiness',
            '@id' => url('/').'#business',
            'name' => $info['name'],
            'description' => $info['tagline'],
            'url' => url('/'),
            'logo' => asset('favicon.svg'),
            'image' => $this->seo->shareImage()['url'],
            'telephone' => $info['phone_href'],
            'email' => $info['email'],
            'address' => $info['office'] === '' ? null : self::address($info['office']),
            'areaServed' => ['@type' => 'City', 'name' => 'Chicago'],
            'openingHoursSpecification' => $hours ? [['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => self::DAYS, 'opens' => $info['opens'], 'closes' => $info['closes']]] : null,
            'priceRange' => $rates->isEmpty() ? null : money($rates->first(), 'never').($rates->last() > $rates->first() ? '–'.money($rates->last(), 'never') : '').' per hour',
            'sameAs' => array_values(array_filter($info['social'])),
        ], fn ($value) => $value !== null && $value !== '' && $value !== []);
    }

    /** @return array<string, mixed> */
    public function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => url('/').'#website',
            'name' => (string) site('name'),
            'url' => url('/'),
            'inLanguage' => 'en-US',
            'publisher' => ['@id' => url('/').'#business'],
        ];
    }

    /**
     * @param  Collection<int, Fluent>  $faqs
     * @return array<string, mixed>|null none when the page shows no questions
     */
    public function faqPage(Collection $faqs): ?array
    {
        if ($faqs->isEmpty()) {
            return null;
        }

        return [
            '@type' => 'FAQPage',
            'mainEntity' => $faqs->map(fn (Fluent $faq) => [
                '@type' => 'Question',
                'name' => (string) $faq->question,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => (string) $faq->answer],
            ])->values()->all(),
        ];
    }

    /**
     * "DuSable Harbor, Chicago, IL 60601" → a PostalAddress; an office written another way is kept as one line.
     *
     * @return array<string, string>|string
     */
    public static function address(string $office): array|string
    {
        if (! preg_match('/^(?<street>.+?),\s*(?<city>[^,]+?),\s*(?<region>[A-Z]{2})\s+(?<zip>\d{5}(?:-\d{4})?)$/', trim($office), $m)) {
            return $office;
        }

        return [
            '@type' => 'PostalAddress',
            'streetAddress' => $m['street'],
            'addressLocality' => $m['city'],
            'addressRegion' => $m['region'],
            'postalCode' => $m['zip'],
            'addressCountry' => 'US',
        ];
    }

    /**
     * JSON for a <script type="application/ld+json">: "<", ">", "&" and quotes are escaped as \u…, so text from the
     * admin can never close the script tag.
     *
     * @param  array<string, mixed>  $data
     */
    public static function json(array $data): string
    {
        return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<array<string, mixed>|null>  $nodes
     * @return array<string, mixed>
     */
    private static function graph(array $nodes): array
    {
        return ['@context' => 'https://schema.org', '@graph' => array_values(array_filter($nodes))];
    }
}
