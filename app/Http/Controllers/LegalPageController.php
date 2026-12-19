<?php

namespace App\Http\Controllers;

use App\Services\LegalPageService;
use Illuminate\View\View;

/** The legal pages (10.C.5): Terms, Privacy and the Cancellation policy, as saved in Admin → Website → Legal pages. */
class LegalPageController extends Controller
{
    public function __invoke(string $page, LegalPageService $legal): View
    {
        $content = $legal->current($page);

        return view('pages.legal.show', [
            'legalPage' => $page,
            'meta' => LegalPageService::PAGES[$page],
            'content' => $content,
            'rendered' => $legal->render($content['body']),
            'preview' => false,
        ]);
    }
}
