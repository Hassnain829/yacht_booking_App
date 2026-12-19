<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HomePageRequest;
use App\Http\Requests\Admin\PageCopyRequest;
use App\Http\Requests\Admin\SeoRequest;
use App\Models\Experience;
use App\Services\MediaService;
use App\Services\SiteContentService;
use App\Support\IconNames;
use App\Support\Seo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

/**
 * Admin → Website → Home page (10.C.3), → Pages (10.C.4) and → Search & sharing (10.D): the page copy, one form per
 * screen, saved through SiteContentService (only the changed fields, audit-logged, the cache cleared). New photos are
 * stored first (MediaService: random names; WebP, the share photo a JPEG) and deleted again if the save fails.
 */
class WebsiteContentController extends Controller
{
    public function home(SiteContentService $content): View
    {
        Gate::authorize('manage-content');

        return view('admin.website.home', [
            'home' => $content->get('home'),
            'experiences' => Experience::query()->orderBy('name')->get(['slug', 'name', 'is_active'])
                ->mapWithKeys(fn (Experience $e) => [$e->slug => $e->name.($e->is_active ? '' : ' (hidden on the site)')])->all(),
            'icons' => IconNames::options(),
        ]);
    }

    public function updateHome(HomePageRequest $request, SiteContentService $content, MediaService $media): RedirectResponse
    {
        $values = $request->values($content->get('home'));
        $stored = [];
        try {
            foreach ($request->photos() as $list => $files) {
                foreach ($files as $i => $file) {
                    $values[$list][$i]['image'] = $stored[] = $media->storeImage($file, 'content', variants: false)->path;
                }
            }
            $changed = $content->update('home', $values, $request->user());
        } catch (Throwable $e) {
            $media->deleteFiles('public', $stored);
            throw $e;
        }

        return redirect()->route('admin.website.home')->with('status', $changed === [] ? 'Nothing changed.' : 'Home page saved — it shows on the website now.');
    }

    public function pages(SiteContentService $content): View
    {
        Gate::authorize('manage-content');

        return view('admin.website.pages', [
            'copy' => collect(PageCopyRequest::PAGES)->mapWithKeys(fn (string $label, string $page) => [$page => $content->get($page)])->all(),
        ]);
    }

    public function updatePages(PageCopyRequest $request, SiteContentService $content): RedirectResponse
    {
        $changed = [];
        foreach ($request->values() as $page => $values) {
            $changed = [...$changed, ...$content->update($page, $values, $request->user())];
        }

        return redirect()->route('admin.website.pages')->with('status', $changed === [] ? 'Nothing changed.' : 'Pages saved — they show on the website now.');
    }

    public function seo(SiteContentService $content, Seo $seo): View
    {
        Gate::authorize('manage-content');

        return view('admin.website.seo', [
            'saved' => $content->get('seo'),
            'pages' => collect(Seo::PAGES)->map(fn (array $page) => [
                'label' => $page[0],
                'url' => route($page[1]),
                'path' => trim((string) parse_url(route($page[1]), PHP_URL_PATH), '/'), // the preview's "domain › path"
            ])->all(),
            'share' => $seo->shareImage(),
            'business' => (string) site('name'),
        ]);
    }

    public function updateSeo(SeoRequest $request, SiteContentService $content, MediaService $media): RedirectResponse
    {
        $values = $request->values();
        $stored = null;
        try {
            if ($request->file('share_photo') !== null) {
                $values['share_image'] = $stored = $media->storeShareImage($request->file('share_photo'), 'content')->path;
            }
            $changed = $content->update('seo', $values, $request->user());
        } catch (Throwable $e) {
            if ($stored !== null) {
                $media->deleteFiles('public', [$stored]);
            }
            throw $e;
        }

        return redirect()->route('admin.website.seo')->with('status', $changed === [] ? 'Nothing changed.' : 'Saved — search engines see it the next time they visit; link previews may take a few days to refresh.');
    }
}
