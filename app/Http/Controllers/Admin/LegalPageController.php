<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LegalPageRequest;
use App\Models\LegalPageVersion;
use App\Services\LegalPageService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin → Website → Legal pages (10.C.5): edit the Terms, Privacy and Cancellation policy pages (LegalPageService —
 * every save is a new version, audit-logged), preview the page as guests will see it without saving, and read an
 * earlier version (and copy its text back into the form, to save again).
 */
class LegalPageController extends Controller
{
    public function index(): RedirectResponse
    {
        Gate::authorize('manage-content');

        return redirect()->route('admin.website.legal.edit', 'terms');
    }

    public function edit(Request $request, string $page, LegalPageService $legal): View
    {
        Gate::authorize('manage-content');

        $current = $legal->current($page);
        // "Use this text" from an earlier version: its words fill the form; nothing is saved until Save changes.
        $from = null;
        if (is_string($request->query('from'))) {
            $from = LegalPageVersion::query()->where('page', $page)->where('ulid', $request->query('from'))->firstOrFail();
        }

        return view('admin.website.legal', [
            'legalPage' => $page,
            'pages' => LegalPageService::PAGES,
            'current' => $current,
            'form' => $from === null ? $current : ['heading' => $from->heading, 'intro' => $from->intro, 'body' => $from->body] + $current,
            'from' => $from,
            'versions' => $legal->versions($page),
            'tokens' => LegalPageService::TOKENS,
        ]);
    }

    public function update(LegalPageRequest $request, string $page, LegalPageService $legal): RedirectResponse
    {
        $version = $legal->save($page, $request->content(), $request->boolean('new_date'), $request->validated('base'), $request->user());

        return redirect()->route('admin.website.legal.edit', $page)
            ->with('status', $version === null ? 'Nothing changed.' : LegalPageService::PAGES[$page]['label'].' saved — it shows on the website now.');
    }

    /** The page as guests would see it with this text — in a new tab, nothing saved. */
    public function preview(LegalPageRequest $request, string $page, LegalPageService $legal): View
    {
        $content = $request->content() + [
            'updated_on' => $request->boolean('new_date') ? CarbonImmutable::now(config('app.display_timezone'))->toDateString() : $legal->current($page)['updated_on'],
        ];

        return view('pages.legal.show', [
            'legalPage' => $page,
            'meta' => LegalPageService::PAGES[$page],
            'content' => $content,
            'rendered' => $legal->render($content['body']),
            'preview' => true,
        ]);
    }

    public function version(string $page, LegalPageVersion $version, LegalPageService $legal): View
    {
        Gate::authorize('manage-content');
        abort_unless($version->page === $page, 404);

        return view('admin.website.legal-version', [
            'legalPage' => $page,
            'meta' => LegalPageService::PAGES[$page],
            'version' => $version->loadMissing('user:id,name'),
            'isCurrent' => $legal->current($page)['version'] === $version->ulid,
            'rendered' => $legal->render($version->body),
        ]);
    }
}
