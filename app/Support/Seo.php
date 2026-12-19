<?php

namespace App\Support;

use App\Services\MediaService;
use App\Services\SiteContentService;
use Illuminate\Support\Facades\Storage;

/**
 * Search & sharing (10.D): what search engines and link previews show for the public pages. Edited in Admin → Website
 * → Search & sharing (SiteContentService page "seo": DEFAULTS until the admin changes a field). A page asks for its
 * key (`'seo' => 'about'` on layouts.app) and partials/head prints the title, description and share photo; pages
 * whose words come from a record (a boat, a legal page) pass their own title and description instead.
 *
 * Titles and descriptions may say {business} for the business name (Settings → Business details).
 */
final class Seo
{
    /** key => [label in the admin, route of the page]. A new page here needs its two fields in DEFAULTS['seo']. */
    public const PAGES = [
        'home' => ['Home page', 'home'],
        'yachts' => ['Yachts', 'yachts.index'],
        'experiences' => ['Experiences', 'experiences.index'],
        'about' => ['About us', 'about'],
        'contact' => ['Contact us', 'contact'],
        'list_boat' => ['List your boat', 'list-your-boat'],
        'captains' => ['Captain with us', 'captains.apply'],
    ];

    /** Search results show about 60 characters of a title and 155–160 of a description. */
    public const TITLE_MAX = 50;

    public const DESCRIPTION_MAX = 160;

    public const SEPARATOR = ' — ';

    public function __construct(private SiteContentService $content) {}

    /**
     * A page's words for search results: `title` as the admin wrote it, `full_title` as the browser tab and Google
     * show it (the home page leads with the business name, the others end with it), and `description`.
     *
     * @return array{title: string, full_title: string, description: string}
     */
    public function page(string $key): array
    {
        $seo = $this->content->get('seo');
        $title = $this->fill((string) ($seo[$key.'_title'] ?? ''));

        return [
            'title' => $title,
            'full_title' => self::fullTitle($title, $key === 'home'),
            'description' => $this->fill((string) ($seo[$key.'_description'] ?? '')),
        ];
    }

    /** "About Us — Chicago Yacht Booking"; the home page: "Chicago Yacht Booking — Private Yacht Charters…". */
    public static function fullTitle(string $title, bool $home = false): string
    {
        $name = (string) site('name');
        if ($title === '') {
            return $name;
        }

        return $home ? $name.self::SEPARATOR.$title : $title.self::SEPARATOR.$name;
    }

    /**
     * The share photo as an absolute address (link previews need one), with its size when it is ours — a design
     * photo or an upload, both exactly MediaService::SHARE_SIZE.
     *
     * @return array{url: string, width: int, height: int}
     */
    public function shareImage(): array
    {
        $path = (string) $this->content->get('seo')['share_image'];
        [$width, $height] = MediaService::SHARE_SIZE;

        return [
            'url' => match (true) {
                $path === '' => asset(SiteContentService::DEFAULTS['seo']['share_image']),
                SiteContentService::isDesignImage($path) => asset($path),
                default => url(Storage::disk('public')->url($path)), // root-relative on the disk; previews need the host
            },
            'width' => $width,
            'height' => $height,
        ];
    }

    /** The Google Search Console code (the `content` of its meta tag), or ''. */
    public function googleVerification(): string
    {
        return (string) $this->content->get('seo')['google_verification'];
    }

    /** {business} → the business name. */
    public function fill(string $text): string
    {
        return trim(str_replace('{business}', (string) site('name'), $text));
    }
}
