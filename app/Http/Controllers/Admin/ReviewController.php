<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordLifecycleRequest;
use App\Http\Requests\Admin\ReviewRatingRequest;
use App\Http\Requests\Admin\ReviewRequest;
use App\Models\Review;
use App\Services\AuditService;
use App\Services\RecordWriter;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin → Website → Reviews (10.C.2): the guest reviews on the home page's carousel (shown ones, in order) and the
 * overall rating ("4.9 from 1,200+ guest reviews", saved in Settings). Each save is audit-logged; deleting is final
 * and needs a reason and the password. The public catalog's content cache is cleared by the model events.
 */
class ReviewController extends Controller
{
    public function index(SettingsService $settings): View
    {
        Gate::authorize('viewAny', Review::class);

        return view('admin.reviews.index', [
            'reviews' => Review::query()->orderByDesc('is_active')->orderBy('sort')->orderBy('id')->get(),
            'rating' => ['value' => ((int) $settings->get('rating_tenths', 49)) / 10, 'count' => (string) $settings->get('rating_count', '')],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Review::class);

        return view('admin.reviews.form', ['review' => new Review(['rating' => 5, 'is_active' => true, 'sort' => ((int) Review::query()->max('sort')) + 10])]);
    }

    public function store(ReviewRequest $request, RecordWriter $writer): RedirectResponse
    {
        $review = new Review;
        $writer->save($review, $request->validated(), $request->user());

        return redirect()->route('admin.reviews.index')->with('status', "{$review->name}'s review was added.");
    }

    public function edit(Review $review): View
    {
        Gate::authorize('viewAny', Review::class);

        return view('admin.reviews.form', ['review' => $review]);
    }

    public function update(ReviewRequest $request, Review $review, RecordWriter $writer): RedirectResponse
    {
        $writer->save($review, $request->validated(), $request->user());

        return redirect()->route('admin.reviews.index')->with('status', 'Changes saved.');
    }

    public function destroy(RecordLifecycleRequest $request, Review $review, AuditService $audit): RedirectResponse
    {
        DB::transaction(function () use ($review, $request, $audit): void {
            $review->delete();
            $audit->record('review.deleted', $review, $review->only(['name', 'trip', 'rating', 'quote']), [], $request->reason(), $request->user());
        });

        return redirect()->route('admin.reviews.index')->with('status', "{$review->name}'s review was deleted.");
    }

    /** The overall rating on the home and About pages. */
    public function rating(ReviewRatingRequest $request, SettingsService $settings): RedirectResponse
    {
        $changed = $settings->update($request->values(), $request->user(), 'Overall rating changed in Admin → Website → Reviews.');

        return redirect()->route('admin.reviews.index')->with('status', $changed === [] ? 'Nothing changed.' : 'Overall rating saved.');
    }
}
