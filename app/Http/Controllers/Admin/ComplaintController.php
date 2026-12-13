<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ComplaintStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResolveComplaintRequest;
use App\Models\BookingComplaint;
use App\Services\CancellationPolicyService;
use App\Services\ComplaintService;
use App\Services\LedgerService;
use App\Services\SettingsService;
use App\Support\Admin\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin → Complaints (PLAN §7.6, 7.4): guests' reports, open ones first (oldest first — the queue), each with the
 * guest's words and photos, the owner's response, the earnings on hold and what can still be deducted or refunded.
 * Resolving is a sensitive action (a reason + the password, audit-logged): no action, a deduction, a refund, both,
 * or reject (ComplaintService).
 */
class ComplaintController extends Controller
{
    public const TABS = ['open', 'closed'];

    public function index(Request $request, LedgerService $ledger, CancellationPolicyService $policy, SettingsService $settings): View
    {
        Gate::authorize('resolve-complaints');
        $tab = (new ListQuery($request))->pick('tab', self::TABS, 'open');
        $complaints = BookingComplaint::query()
            ->when($tab === 'open', fn ($query) => $query->where('status', ComplaintStatus::Open)->orderBy('opened_at')->orderBy('id'))
            ->when($tab === 'closed', fn ($query) => $query->where('status', '!=', ComplaintStatus::Open)->orderByDesc('resolved_at')->orderByDesc('id'))
            ->with(['booking.boat', 'booking.captain', 'owner', 'photos', 'refund', 'resolvedBy'])
            ->paginate(ListQuery::PER_PAGE)->withQueryString();
        $items = $complaints->getCollection();

        return view('admin.finance.complaints', [
            'tab' => $tab,
            'complaints' => $complaints,
            'counts' => ['open' => BookingComplaint::query()->where('status', ComplaintStatus::Open)->count()],
            'held' => $ledger->heldFor($items),
            'limits' => $items->filter->isOpen()->mapWithKeys(fn (BookingComplaint $complaint) => [$complaint->getKey() => [
                'deduction' => $complaint->owner_id === null ? 0 : $ledger->deductibleCents($complaint->booking),
                'captain' => $ledger->captainDeductibleCents($complaint->booking), // D29: our captain's pay for the trip
                'refund' => $policy->refundableCents($complaint->booking),
            ]])->all(),
            'outcomes' => ResolveComplaintRequest::outcomes(),
            'windowHours' => (int) $settings->get('complaint_window_hours', 72),
        ]);
    }

    public function resolve(ResolveComplaintRequest $request, BookingComplaint $complaint, ComplaintService $complaints): RedirectResponse
    {
        $complaint = $complaints->resolve($complaint, $request->user(), $request->outcome(), $request->deductionCents(), $request->refundCents(), $request->note(), $request->reason(), $request->captainDeductionCents());

        return redirect()->route('admin.complaints.index', ['tab' => 'closed'])->withFragment('complaint-'.$complaint->ulid)
            ->with('status', $complaint->status === ComplaintStatus::Rejected ? 'Complaint rejected. The guest and the owner were emailed.' : 'Complaint resolved. The guest and the owner were emailed.');
    }
}
