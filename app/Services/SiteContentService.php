<?php

namespace App\Services;

use App\Models\SiteContent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * The website's page copy (10.C.3–10.C.4): Admin → Website → Home page and → Pages. DEFAULTS is the copy the site was
 * designed with; a page's row in `site_contents` holds only what the admin changed, so a new field shows its default
 * until someone edits it. Reads are cached per page (cleared on save); a save is audit-logged with only the fields
 * that changed. A photo the admin replaces is deleted once the save commits — never one of the site's own design
 * photos (`images/…`).
 *
 * Headings mark the words shown in gold italics with stars: "Chicago's best moments are *on the water*" (accent()).
 */
class SiteContentService
{
    public const CACHE_PREFIX = 'site.content.v1.';

    /** @var array<string, array<string, mixed>> page => field => the designed copy */
    public const DEFAULTS = [
        'home' => [
            'hero_badge' => "Chicago's Premier Yacht Charters",
            'hero_title' => 'Your Private Yacht *on Lake Michigan*',
            'hero_text' => 'Skyline sunsets, Playpen swim parties, Navy Pier fireworks and river architecture cruises. Every package includes a licensed captain — for groups of 2 to 80, seven days a week.',
            'stats' => [
                ['value' => 25, 'suffix' => 'K+', 'label' => 'Guests hosted'],
                ['value' => 4800, 'suffix' => '+', 'label' => 'Charters'],
                ['value' => 20, 'suffix' => '+', 'label' => 'Licensed captains'],
                ['value' => 4, 'suffix' => '', 'label' => 'Chicago harbors'],
            ],
            'trusted_by' => ['Lakeview Partners', 'Northwind Group', 'Loop Capital Co.', 'Riverside Health', 'Union Station Labs', 'Wacker & Co.'],
            'experiences_title' => "Chicago's best moments are *on the water*",
            'experiences_text' => "Pick a signature experience — we'll match you with the right yacht, the right route and the perfect departure time.",
            'tiles' => [
                ['experience' => 'playpen', 'label' => 'Swim & Party', 'title' => 'The Playpen', 'text' => "Anchor, float and swim at Chicago's favorite on-the-water hangout.", 'image' => 'images/site/group-boat.webp', 'alt' => 'A yacht anchored among boats in the Chicago Playpen'],
                ['experience' => 'river', 'label' => 'Sightseeing', 'title' => 'Chicago River', 'text' => 'Cruise the canyon of skyscrapers on a private architecture tour.', 'image' => 'images/site/river-tour.webp', 'alt' => 'A tour boat on the Chicago River between skyscrapers'],
                ['experience' => 'fireworks', 'label' => 'Wed & Sat nights', 'title' => 'Navy Pier Fireworks', 'text' => 'Front-row, private seats to the summer fireworks show.', 'image' => 'images/exp-fireworks.jpg', 'alt' => 'Couple watching fireworks over the water'],
            ],
            'occasions_title' => "Whatever you're celebrating, there's a yacht for it.",
            'occasions_text' => "Tell us the occasion and we'll handle the details — décor, catering, playlists and the perfect route.",
            'occasions' => [
                ['experience' => 'celebration', 'text' => 'Décor, champagne flutes and a celebration playlist, ready when you board.', 'image' => 'images/site/yacht-party.webp'],
                ['experience' => 'corporate', 'text' => 'Client entertaining and team events with catering coordination and invoicing.', 'image' => 'images/site/wine-boat.webp'],
                ['experience' => 'proposal', 'text' => 'Roses, champagne and a private sunset route planned down to the minute.', 'image' => 'images/site/couple-boat.webp'],
                ['experience' => 'sunset', 'text' => 'Golden hour on the lake as the city lights flicker on.', 'image' => 'images/site/skyline-dusk.webp'],
                ['experience' => 'private', 'text' => 'Your yacht, your route — skyline, beaches or simply open water.', 'image' => 'images/site/sailboat-sunset.webp'],
            ],
            'why_title' => 'Local captains. *Honest pricing.* Zero hassle.',
            'why_text' => "We're Chicago boaters who got tired of hidden fees and confusing booking. So we built a better way: real-time availability, all-in packages with your captain already included, and a team that answers the phone.",
            'why' => [
                ['icon' => 'ship-wheel', 'title' => 'Captain included', 'text' => 'Every package comes with a licensed, background-checked captain. No extra hiring.'],
                ['icon' => 'cloud-sun', 'title' => 'Weather guarantee', 'text' => 'If the captain calls it, you reschedule free or get a full refund.'],
                ['icon' => 'badge-dollar-sign', 'title' => 'Transparent pricing', 'text' => 'See your full total before checkout — charter, captain, fees and tax.'],
                ['icon' => 'zap', 'title' => 'Instant booking', 'text' => 'Live calendar, real time slots, and instant confirmation in under 3 minutes.'],
            ],
            'steps_title' => 'Book your Chicago yacht in *3 easy steps*',
            'steps_text' => 'From the first click to the dock — most guests are booked in under three minutes.',
            'steps' => [
                ['title' => 'Find your yacht', 'text' => 'Search the fleet by date and group size. Add a Chicago experience like sunset, the Playpen or fireworks if you like.'],
                ['title' => 'Pick date, time & duration', 'text' => 'Right on the yacht page: live availability on the calendar, then a departure time that works for you.'],
                ['title' => 'Check out & set sail', 'text' => 'Pay securely at checkout and you are booked at once. Your captain meets you at the dock — just bring the crew.'],
            ],
            'cta_badge' => 'Summer dates are filling fast',
            'cta_title' => 'Ready to see Chicago *from the water?*',
            'cta_text' => 'Pick your yacht, choose your experience and lock in your date in under three minutes.',
        ],
        'about' => [
            'hero_title' => 'Chicago boaters, *at your service*',
            'hero_text' => 'We started with one boat and a simple idea: booking a yacht in Chicago should be as easy and honest as booking a table.',
            'story_title' => "From one sailboat to *Chicago's favorite* charter fleet",
            'story_1' => 'Chicago Yacht Booking began with a single sailboat at Belmont Harbor and a captain who loved showing friends the skyline from the lake. Word spread, the calendar filled, and we realized something: people wanted the experience, but hated the hassle.',
            'story_2' => "So we built the company we'd want to book with. Live availability. Clear, all-in pricing with the captain already included. A team that picks up the phone. Today we run a hand-picked fleet from {harbors} — and every charter still gets the same care as that very first sail.",
            'since_year' => 2016,
            'promises_title' => 'Three promises on *every charter*',
            'promises_text' => 'The same standard on every boat we list — whether it is a six-guest sailboat or the superyacht.',
            'promises' => [
                ['title' => 'Safety first, always', 'text' => 'USCG-licensed captains, fully insured yachts, inspected safety gear and conservative weather calls. No exceptions.'],
                ['title' => 'Local expertise', 'text' => 'Our captains know every corner of the lakefront — where to anchor, when the light is perfect and how to skip the crowds.'],
                ['title' => 'Real hospitality', 'text' => 'From the first call to the last line tied, we treat every booking like a celebration — because it usually is.'],
            ],
            'cta_badge' => 'Your captain is ready',
            'cta_title' => 'Come sail *with us*',
            'cta_text' => "Choose your yacht and experience in minutes — or tell us what you have in mind and we'll plan it with you.",
        ],
        'experiences' => [
            'hero_title' => 'Experiences *& Events*',
            'hero_text' => "Chicago's favourite ways to spend a few hours on the water — each with its own route and departure times, planned by our captains. Pick one, choose your yacht and how many hours, and we handle the rest.",
        ],
        'contact' => [
            'hero_title' => "Let's plan your *day on the water*",
            'hero_text' => 'Questions, custom events or group quotes — our crew replies within the hour.',
        ],
        // Search & sharing (10.D, App\Support\Seo): each page's title in search results (the business name is added)
        // and its description; the share photo apps show with a link; the Google Search Console code.
        'seo' => [
            'home_title' => 'Private Yacht Charters on Lake Michigan',
            'home_description' => 'Book a private yacht in Chicago: sunset skyline cruises, Playpen swim parties, Navy Pier fireworks and river architecture tours. Licensed captain included.',
            'yachts_title' => 'Chicago Yacht Charters & Boat Rentals',
            'yachts_description' => 'Browse our Chicago charter fleet — motor yachts, sailboats and more. Search by date, group size and experience; a licensed captain comes with every boat.',
            'experiences_title' => 'Boat Tours, Parties & Events in Chicago',
            'experiences_description' => 'Sunset skyline cruises, Playpen swim parties, Navy Pier fireworks, river architecture tours, proposals and corporate charters on Lake Michigan.',
            'about_title' => 'About Us',
            'about_description' => '{business} began with one sailboat at Belmont Harbor. Meet our USCG-licensed captains and the Chicago harbors we sail from.',
            'contact_title' => 'Contact Us',
            'contact_description' => 'Questions, custom events or group quotes? Call, email or message the {business} crew — we reply within the hour.',
            'list_boat_title' => 'List Your Boat',
            'list_boat_description' => 'List your boat or yacht on {business} and earn from captained charters, with secure payouts and full control of your calendar.',
            'captains_title' => 'Captain With Us',
            'captains_description' => 'Licensed USCG captains: apply to take private yacht charters on Lake Michigan and the Chicago River with {business}.',
            'share_image' => 'images/site/share-default.jpg',
            'google_verification' => '',
        ],
    ];

    /** @return array<string, mixed> the page's copy: the admin's changes over the defaults */
    public function get(string $page): array
    {
        $defaults = self::DEFAULTS[$page] ?? throw new InvalidArgumentException("Unknown page: {$page}");
        $saved = rescue(fn () => Cache::rememberForever(self::CACHE_PREFIX.$page, fn () => SiteContent::query()->where('key', $page)->value('value') ?? []), [], report: false);

        return array_replace($defaults, array_intersect_key(is_array($saved) ? $saved : [], $defaults));
    }

    /**
     * Saves the given fields (known ones only; unchanged ones skipped), logs what changed and clears the cache.
     * Photos that were replaced are deleted after the commit.
     *
     * @param  array<string, mixed>  $values
     * @return list<string> the fields that changed
     */
    public function update(string $page, array $values, User $actor): array
    {
        $defaults = self::DEFAULTS[$page] ?? throw new InvalidArgumentException("Unknown page: {$page}");
        $unknown = array_diff(array_keys($values), array_keys($defaults));
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown field: '.implode(', ', $unknown));
        }

        $current = $this->get($page);
        $changed = array_keys(array_filter($values, fn ($value, $key) => $current[$key] !== $value, ARRAY_FILTER_USE_BOTH));
        if ($changed === []) {
            return [];
        }

        DB::transaction(function () use ($page, $values, $changed, $current, $actor): void {
            $row = SiteContent::query()->lockForUpdate()->firstOrNew(['key' => $page]);
            $row->value = array_replace($row->value ?? [], array_intersect_key($values, array_flip($changed)));
            $row->save();
            app(AuditService::class)->record('content.updated', $row, ['page' => $page] + array_intersect_key($current, array_flip($changed)), ['page' => $page] + array_intersect_key($values, array_flip($changed)), null, $actor);
        });
        Cache::forget(self::CACHE_PREFIX.$page);

        $replaced = array_diff(self::imagePaths($current), self::imagePaths(array_replace($current, $values)));
        $uploads = array_values(array_filter($replaced, fn (string $path) => ! self::isDesignImage($path)));
        if ($uploads !== []) {
            DB::afterCommit(fn () => app(MediaService::class)->deleteFiles('public', $uploads));
        }

        return $changed;
    }

    /** A design photo shipped with the site (public/images), not an upload. */
    public static function isDesignImage(string $path): bool
    {
        return str_starts_with($path, 'images/');
    }

    /** The address of a content photo: a design photo from public/, an upload from the public disk (root-relative). */
    public static function imageUrl(?string $path): string
    {
        return match (true) {
            blank($path) => asset(PublicCatalog::PLACEHOLDER),
            self::isDesignImage($path) => asset($path),
            default => Storage::disk('public')->url($path),
        };
    }

    /**
     * A heading with its accent: the text is escaped first, then the words between *stars* become <em> (gold italics
     * on the site). `$break` puts a line break before the accent from the sm breakpoint (the home hero).
     */
    public static function accent(string $text, bool $break = false): HtmlString
    {
        $html = preg_replace('/\*([^*]+)\*/', ($break ? '<br class="hidden sm:block">' : '').'<em>$1</em>', e($text), 1) ?? e($text);

        return new HtmlString(str_replace('*', '', $html));
    }

    /** Text without the accent stars (a page title, an image caption). */
    public static function plain(string $text): string
    {
        return trim(str_replace('*', '', $text));
    }

    /**
     * Every photo path in a page's copy (tiles, occasions, the share photo).
     *
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    private static function imagePaths(array $content): array
    {
        $paths = [];
        foreach ($content as $key => $value) {
            if (is_string($value) && str_ends_with((string) $key, '_image') && $value !== '') {
                $paths[] = $value;
            }
            if (is_array($value)) {
                foreach ($value as $item) {
                    if (is_array($item) && is_string($item['image'] ?? null)) {
                        $paths[] = $item['image'];
                    }
                }
            }
        }

        return $paths;
    }
}
