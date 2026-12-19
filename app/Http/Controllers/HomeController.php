<?php

namespace App\Http\Controllers;

use App\Services\PublicCatalog;
use App\Services\SiteContentService;
use Illuminate\Support\Fluent;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** The catalog (boats, experiences), the reviews / questions / gallery (10.C.2, 10.C.4) and the page's copy (10.C.3). */
    public function __invoke(PublicCatalog $catalog, SiteContentService $content): View
    {
        $yachts = $catalog->yachts();
        $home = $content->get('home');

        return view('pages.home', [
            // Fleet tabs: each tab shows up to three boats.
            'fleetTabs' => [
                'all' => ['label' => 'All', 'yachts' => $catalog->featuredYachts()->take(3)],
                'small' => ['label' => 'Up to 13', 'yachts' => $yachts->where('max_guests', '<=', 13)->take(3)->values()],
                'large' => ['label' => '14 – 80 guests', 'yachts' => $yachts->where('max_guests', '>', 13)->take(3)->values()],
            ],
            'experiences' => $catalog->experiences(),
            'home' => $home,
            'stats' => collect($home['stats'])->map(fn (array $stat) => new Fluent($stat)),
            'rating' => $catalog->rating(),
            'trustedBy' => $home['trusted_by'],
            'testimonials' => $catalog->reviews(),
            'gallery' => $catalog->gallery(),
            'faqs' => $catalog->faqs('home'),
            'today' => now(config('app.display_timezone'))->toDateString(),
        ]);
    }
}
