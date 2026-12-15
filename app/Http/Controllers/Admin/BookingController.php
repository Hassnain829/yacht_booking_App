<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BoatOwnership;
use App\Enums\BookingStatus;
use App\Enums\CaptainSource;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BookingNotesRequest;
use App\Http\Requests\Admin\BookingStatusRequest;
use App\Models\Booking;
use App\Models\Refund;
use App\Notifications\BookingConfirmed;
use App\Services\AuditService;
use App\Services\BookingService;
use App\Services\CancellationPolicyService;
use App\Services\CaptainEligibility;
use App\Services\ReceiptService;
use App\Services\SettingsService;
use App\Support\Admin\BookingNextStep;
use App\Support\Admin\ListQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

/**
 * Admin → Bookings (PLAN 4.8): the list (search, whitelisted filters and sort, pages), a month calendar, and a
 * booking's page — guest contact (admin only), every price line, payments, history, notes and the status changes
 * allowed now (BookingService). Expired holds are left out unless asked for. Since 5.4 the page also cancels with a
 * refund, refunds, and approves / declines a guest's refund (BookingRefundController); the list finds the bookings
 * whose refund waits for approval. Captain assignment comes with Phase 8.
 */
class BookingController extends Controller
{
    private const SORTS = ['date' => 'starts_at', 'total' => 'total_cents', 'guests' => 'guests', 'ref' => 'reference', 'booked' => 'created_at'];

    public function index(Request $request): View
    {
        Gate::authorize('manage-bookings');

        $list = new ListQuery($request);
        $q = $list->search();
        $status = $list->pick('status', array_map(fn (BookingStatus $s) => $s->value, BookingStatus::cases()));
        $when = $list->pick('when', ['upcoming', 'past']);
        $kind = $list->pick('kind', [BoatOwnership::House->value, BoatOwnership::Owner->value]);
        $captain = $list->pick('captain', ['none', 'expired', 'unacknowledged', 'assigned']);
        $refund = $list->pick('refund', ['requested']);
        [$sort, $column, $dir] = $list->sort(self::SORTS, 'date', 'desc');
        $like = '%'.addcslashes($q, '%_\\').'%';

        $bookings = Booking::query()
            ->with(['boat:id,title,ownership', 'experience:id,name', 'captain:id,name'])
            ->withCount(['refunds as refunds_awaiting' => fn ($query) => $query->where('status', RefundStatus::Requested)])
            ->when($refund, fn ($query) => $query->whereHas('refunds', fn ($refunds) => $refunds->where('status', RefundStatus::Requested)))
            ->when($status, fn ($query) => $query->where('status', $status), fn ($query) => $query->where('status', '!=', BookingStatus::Expired))
            ->when($q !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('reference', 'like', $like)
                ->orWhere('contact_first_name', 'like', $like)
                ->orWhere('contact_last_name', 'like', $like)
                ->orWhere('contact_email', 'like', $like)
                ->orWhereHas('boat', fn ($boat) => $boat->where('title', 'like', $like))))
            ->when($when === 'upcoming', fn ($query) => $query->where('ends_at', '>', now()))
            ->when($when === 'past', fn ($query) => $query->where('ends_at', '<=', now()))
            ->when($kind, fn ($query) => $query->whereHas('boat', fn ($boat) => $boat->where('ownership', $kind)))
            ->when($captain === 'none', fn ($query) => $query->whereNull('captain_id')->where('captain_source', CaptainSource::Platform))
            ->when($captain === 'expired', fn ($query) => $query->captainOffersExpired())
            ->when($captain === 'unacknowledged', fn ($query) => $query->captainNotAcknowledged())
            ->when($captain === 'assigned', fn ($query) => $query->whereNotNull('captain_id'))
            ->orderBy($column, $dir)
            ->orderBy('id', $dir)
            ->paginate(ListQuery::PER_PAGE)
            ->withQueryString();

        return view('admin.bookings.index', [
            'bookings' => $bookings,
            'filters' => compact('q', 'status', 'when', 'kind', 'captain', 'refund'),
            'awaitingRefunds' => Refund::query()->awaitingApproval()->count(),
            'statuses' => collect(BookingStatus::cases())->mapWithKeys(fn (BookingStatus $s) => [$s->value => $s->label()])->all(),
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    /** A month of trips, day by day (Chicago dates): held, confirmed and past ones. `?month=2027-06`. */
    public function calendar(Request $request): View
    {
        Gate::authorize('manage-bookings');

        $tz = config('app.display_timezone');
        $today = CarbonImmutable::now($tz);
        $month = $request->query('month');
        $first = is_string($month) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month) ? CarbonImmutable::createFromFormat('!Y-m', $month, $tz) : $today->startOfMonth();
        if ($first->lessThan($today->startOfMonth()->subMonths(24)) || $first->greaterThan($today->startOfMonth()->addMonths(24))) {
            $first = $today->startOfMonth();
        }

        $trips = Booking::query()
            ->with(['boat:id,title', 'experience:id,name'])
            ->whereIn('status', [BookingStatus::Hold, BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::NoShow])
            ->where('starts_at', '>=', $first->utc())
            ->where('starts_at', '<', $first->addMonth()->utc())
            ->orderBy('starts_at')
            ->get()
            ->reject(fn (Booking $booking) => $booking->status === BookingStatus::Hold && ! $booking->isPayable())
            ->groupBy(fn (Booking $booking) => $booking->starts_at->setTimezone($tz)->toDateString());

        return view('admin.bookings.calendar', [
            'first' => $first,
            'today' => $today->toDateString(),
            'trips' => $trips,
            'previous' => $first->subMonth()->format('Y-m'),
            'next' => $first->addMonth()->format('Y-m'),
        ]);
    }

    public function show(Booking $booking, BookingService $bookings, CancellationPolicyService $policy, CaptainEligibility $eligibility, SettingsService $settings): View
    {
        Gate::authorize('manage-bookings');
        $booking->load(['boat.harbor', 'experience', 'items', 'captain.user', 'customer', 'payments', 'promoCode', 'statusHistory.actor', 'refunds.decider', 'disputes', 'captainOffers.captain']);
        // 8.2: who could drive it (every captain, ineligible ones with the reason) while the trip is ahead and ours to staff.
        $staffable = request()->user()->can('assign-captains') && $booking->status === BookingStatus::Confirmed
            && $booking->starts_at->isFuture() && $booking->captain_source === CaptainSource::Platform;
        $canRefund = request()->user()->can('issue-refunds');
        $cancellable = $canRefund && $booking->status === BookingStatus::Confirmed && $booking->ends_at->isFuture();
        $refundable = $policy->refundableCents($booking);

        return view('admin.bookings.show', [
            'booking' => $booking,
            'next' => BookingNextStep::for($booking, $staffable, $canRefund, $refundable),
            'progress' => BookingNextStep::progress($booking),
            'targets' => $bookings->adminTargets($booking),
            'money' => [
                'refundable' => $refundable,
                'fee' => $policy->feeToKeep($booking),
                'card_fee' => $policy->cardFeeCents($booking),
                'preview' => $cancellable ? $policy->preview($booking) : null,
                'max' => $booking->refunds->mapWithKeys(fn (Refund $refund) => [$refund->ulid => $policy->refundableCents($booking, $refund)])->all(),
            ],
            'canRefund' => $canRefund,
            'cancellable' => $cancellable,
            'cancelCauses' => RefundReason::cancelCauses(),
            'refundCauses' => RefundReason::refundCauses(),
            'staffable' => $staffable,
            'candidates' => $staffable ? $eligibility->forBooking($booking) : collect(),
            'offerHours' => (int) $settings->get('captain_offer_hours', 24),
        ]);
    }

    /** The booking's receipt PDF (5.5), as the guest gets it. */
    public function receipt(Booking $booking, ReceiptService $receipts): Response
    {
        Gate::authorize('manage-bookings');
        abort_unless($receipts->isAvailable($booking), 404);

        return $receipts->pdf($booking)->download($receipts->filename($booking));
    }

    public function notes(BookingNotesRequest $request, Booking $booking, BookingService $bookings): RedirectResponse
    {
        $bookings->updateNotes($booking, $request->notes(), $request->user());

        return redirect()->route('admin.bookings.show', $booking->reference)->with('status', 'Notes saved.');
    }

    /** 9.3: the guest's confirmation email (with the .ics) sent again to the booking's contact email; audit-logged. */
    public function resendConfirmation(Request $request, Booking $booking, AuditService $audit): RedirectResponse
    {
        Gate::authorize('manage-bookings');
        abort_unless(in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true) && filled($booking->contact_email), 404);
        Notification::route('mail', [$booking->contact_email => trim($booking->contact_first_name.' '.$booking->contact_last_name)])->notify(new BookingConfirmed($booking));
        $audit->record('booking.confirmation_resent', $booking, [], ['to' => $booking->contact_email], actor: $request->user());

        return redirect()->route('admin.bookings.show', $booking->reference)->with('status', 'The confirmation email was sent again to '.$booking->contact_email.'.');
    }

    public function status(BookingStatusRequest $request, Booking $booking, BookingService $bookings): RedirectResponse
    {
        $to = $request->status();
        $bookings->changeStatusByAdmin($booking, $to, $request->user(), $request->reason());

        return redirect()->route('admin.bookings.show', $booking->reference)->with('status', "{$booking->reference} is now {$to->label()}.");
    }
}
