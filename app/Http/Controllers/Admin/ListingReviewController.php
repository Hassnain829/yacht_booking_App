<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AmenityGroup;
use App\Enums\BoatOwnership;
use App\Enums\BoatStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveListingRequest;
use App\Http\Requests\Admin\ListingNoteRequest;
use App\Http\Requests\Admin\ReviewEditsRequest;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\Experience;
use App\Services\ListingReviewService;
use App\Services\SettingsService;
use App\Support\Admin\ListQuery;
use App\Support\Listing\ListingChecklist;
use App\Support\Listing\ListingOptions;
use App\Support\Listing\StagedChanges;
use App\Support\StartTimes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Listing reviews (PLAN 6.4): the owner listings waiting for the team, and one listing's review page — every detail,
 * the photos, the insurance answers and certificate, the checklist. Approve & publish (the admin confirms the price,
 * captain rate, commission, experiences and address), request changes or reject: each a sensitive action (reason +
 * password + audit log) through ListingReviewService. Published owner boats are managed in Admin → Boats.
 * Since 6.6 a live boat's price / specs / location / insurance edits wait here too ("Edits to review"): approve or
 * decline them.
 */
class ListingReviewController extends Controller
{
    /** The queue's tabs → the statuses in them. */
    private const TABS = [
        'pending' => [BoatStatus::PendingReview],
        'changes' => [BoatStatus::ChangesRequested],
        'drafts' => [BoatStatus::Draft],
        'rejected' => [BoatStatus::Rejected],
        'edits' => [], // live boats with edits waiting (changes_submitted_at)
    ];

    public function index(ListQuery $query): View
    {
        Gate::authorize('viewAny', Boat::class);
        $tab = (string) $query->pick('status', array_keys(self::TABS), 'pending');
        $search = $query->search();
        $owners = Boat::query()->where('ownership', BoatOwnership::Owner);
        $counts = (clone $owners)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $edits = (clone $owners)->whereNotNull('changes_submitted_at');
        $listings = ($tab === 'edits' ? $edits->clone() : (clone $owners)->whereIn('status', self::TABS[$tab]))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', '%'.$search.'%')
                ->orWhereHas('owner', fn ($o) => $o->where('email', 'like', '%'.$search.'%')->orWhere('last_name', 'like', '%'.$search.'%'))))
            ->with(['owner', 'photos', 'insurance'])
            ->withCount('photos')
            ->when($tab === 'pending', fn ($q) => $q->orderBy('submitted_at'), fn ($q) => $tab === 'edits' ? $q->orderBy('changes_submitted_at') : $q->latest('updated_at')) // the oldest first
            ->paginate(20)
            ->withQueryString();

        return view('admin.fleet.listings', [
            'tab' => $tab,
            'search' => $search,
            'listings' => $listings,
            'counts' => collect(self::TABS)->map(fn (array $statuses) => collect($statuses)->sum(fn (BoatStatus $status) => (int) ($counts[$status->value] ?? 0)))->all() + ['edits' => 0],
            'editsCount' => $edits->count(),
        ]);
    }

    public function show(Boat $boat, SettingsService $settings): View
    {
        Gate::authorize('reviewListing', $boat);
        $boat->load(['owner.ownerProfile', 'photos', 'harbor', 'cancellationPolicy', 'amenities', 'availabilityRules', 'insurance.certificate', 'experiences']);
        $commissionBp = (int) $settings->get('commission_bp', 2000);

        return view('admin.fleet.listing', [
            'boat' => $boat,
            'checklist' => ListingChecklist::for($boat),
            'days' => $this->days($boat),
            'amenities' => collect([AmenityGroup::Feature, AmenityGroup::Extra, AmenityGroup::Navigation])
                ->mapWithKeys(fn (AmenityGroup $group) => [$group->label() => $boat->amenities->where('group', $group)->pluck('name')->all()])
                ->filter()
                ->all(),
            'notAllowed' => $boat->rules['not_allowed'] ?? [],
            'advance' => ListingOptions::label('advance_notice', ListingOptions::keyFor('advance_notice', $boat->advance_notice_minutes)),
            'buffer' => ListingOptions::label('buffers', ListingOptions::keyFor('buffers', $boat->buffer_minutes)),
            'commissionBp' => $commissionBp,
            'ownerCommissionBp' => $boat->owner?->ownerProfile?->commission_bp,
            'experiences' => Experience::query()->active()->orderBy('name')->get(['id', 'slug', 'name']),
            'suggestedSlug' => $this->suggestedSlug($boat),
            'staged' => StagedChanges::for($boat),
            'history' => AuditLog::query()->with('actor')->where('subject_type', $boat->getMorphClass())->where('subject_id', $boat->getKey())
                ->where(fn ($q) => $q->where('action', 'like', 'listing.%')->orWhereIn('action', ['boat.listing_started', 'boat.certificate_uploaded', 'boat.insurance_expired']))
                ->latest('id')->limit(20)->get(),
        ]);
    }

    public function approve(ApproveListingRequest $request, Boat $boat, ListingReviewService $review): RedirectResponse
    {
        $review->approve($boat, $request->user(), $request->confirmed(), $request->reason());

        return redirect()->route('admin.listings.show', $boat)->with('status', "{$boat->title} is approved and live on the site. The owner was emailed.");
    }

    public function requestChanges(ListingNoteRequest $request, Boat $boat, ListingReviewService $review): RedirectResponse
    {
        $review->requestChanges($boat, $request->user(), $request->note(), $request->reason());

        return redirect()->route('admin.listings.show', $boat)->with('status', 'Sent back to the owner with your note.');
    }

    public function reject(ListingNoteRequest $request, Boat $boat, ListingReviewService $review): RedirectResponse
    {
        $review->reject($boat, $request->user(), $request->note(), $request->reason());

        return redirect()->route('admin.listings.show', $boat)->with('status', 'Listing rejected. The owner was emailed your note.');
    }

    public function approveEdits(ReviewEditsRequest $request, Boat $boat, ListingReviewService $review): RedirectResponse
    {
        $review->approveChanges($boat, $request->user(), $request->reason());

        return redirect()->route('admin.listings.show', $boat)->with('status', 'The changes are live. The owner was emailed.');
    }

    public function declineEdits(ListingNoteRequest $request, Boat $boat, ListingReviewService $review): RedirectResponse
    {
        $review->declineChanges($boat, $request->user(), $request->note(), $request->reason());

        return redirect()->route('admin.listings.show', $boat)->with('status', 'The changes were declined. The owner was emailed your note.');
    }

    /** @return list<array{name: string, times: string}> Monday first */
    private function days(Boat $boat): array
    {
        $rules = $boat->availabilityRules->keyBy('weekday');
        $days = [];
        foreach (ListingOptions::WEEKDAYS as $key => $weekday) {
            $times = StartTimes::normalize($rules->get($weekday)?->start_times ?? []);
            $days[] = [
                'name' => ucfirst($key),
                'times' => $times === [] || ! $rules->get($weekday)?->is_open ? 'Closed' : StartTimes::label($times[0]).' – '.StartTimes::label($times[count($times) - 1]),
            ];
        }

        return $days;
    }

    /** The draft's "draft-…" address replaced by one from its title, unused by any other boat. */
    private function suggestedSlug(Boat $boat): string
    {
        if (! str_starts_with($boat->slug, 'draft-')) {
            return $boat->slug;
        }
        $base = Str::limit(Str::slug((string) $boat->title), 100, '') ?: 'boat';
        $slug = $base;
        for ($i = 2; Boat::withTrashed()->where('slug', $slug)->whereKeyNot($boat->getKey())->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
