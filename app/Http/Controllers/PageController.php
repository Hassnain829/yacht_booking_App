<?php

namespace App\Http\Controllers;

use App\Services\PublicCatalog;
use Illuminate\View\View;

/** Content pages: about, contact (the Pricing page was removed in 10.C.1). */
class PageController extends Controller
{
    public function about(PublicCatalog $catalog): View
    {
        return view('pages.about', [
            'harbors' => $catalog->harbors(),
            'team' => $catalog->crew(),
            'rating' => $catalog->rating(),
        ]);
    }

    public function contact(PublicCatalog $catalog): View
    {
        return view('pages.contact', [
            'experiences' => $catalog->experiences(),
            'quickAnswers' => $catalog->faqs('contact'),
            'today' => now(config('app.display_timezone'))->toDateString(),
        ]);
    }
}
