<?php

namespace App\Http\Controllers\Account;

use App\Actions\Booking\CancelBooking;
use App\Enums\BookingStatus;
use App\Enums\ComplaintCategory;
use App\Enums\PaymentIntentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\CancelTripRequest;
use App\Models\Booking;
use App\Models\BookingComplaint;
use App\Services\CancellationPolicyService;
use App\Services\PublicCatalog;
use App\Services\ReceiptService;
use App\Services\TripExtensionService;
use App\Support\Booking\CancelReasons;
use App\Support\Booking\ComplaintWindow;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * "My trips" + trip detail (PLAN 4.7): the signed-in guest's own bookings. Someone else's trip is a 404, never a
 * 403 (BookingPolicy). A hold that can still be paid shows with "Finish checkout"; one that ran out is not a trip.
 *
 * Since 5.4 the guest cancels a confirmed trip here (CancelBooking): the time is freed at once and the refund its
 * policy gives — less the card fee — waits for the admin's approval (D23). Since 7.4 the guest reports a problem here
 * after the trip (ComplaintWindow; ComplaintController) and sees what the team decided.
 */
class TripController extends Controller
{
    public function index(Request $request, PublicCatalog $catalog): View
    {
        $now = CarbonImmutable::now();
        $trips = Booking::query()
            ->where('customer_id', $request->user()->getKey())
            ->whereIn('status', [BookingStatus::Hold, BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::Cancelled, BookingStatus::NoShow])
            ->with(['boat.harbor', 'experience', 'refunds', 'complaint', 'payments' => fn ($query) => $query->where('status', PaymentIntentStatus::Succeeded)])
            ->orderBy('starts_at')
            ->get()
            ->reject(fn (Booking $booking) => $booking->status === BookingStatus::Hold && ! $booking->isPayable($now));

        $isUpcoming = fn (Booking $booking) => in_array($booking->status, [BookingStatus::Hold, BookingStatus::Confirmed], true) && $booking->ends_at->greaterThan($now);

        return view('account.trips', [
            'upcoming' => $trips->filter($isUpcoming)->values(),
            'past' => $trips->reject($isUpcoming)->sortByDesc(fn (Booking $booking) => $booking->starts_at->getTimestamp())->values(),
            'covers' => $trips->mapWithKeys(fn (Booking $booking) => [$booking->ulid => $this->cover($booking, $catalog)])->all(),
            'complaintUntil' => ComplaintWindow::until(...),
        ]);
    }

    public function show(Booking $booking, PublicCatalog $catalog, CancellationPolicyService $policy): View|RedirectResponse
    {
        Gate::authorize('view', $booking);
        if ($booking->status === BookingStatus::Hold) {
            abort_unless($booking->isPayable(), 404);

            return redirect()->route('checkout.show', $booking);
        }
        abort_if($booking->status === BookingStatus::Expired, 404);

        $booking->load(['boat.harbor', 'experience', 'items', 'captain', 'refunds', 'complaint.refund', 'payments' => fn ($query) => $query->where('status', PaymentIntentStatus::Succeeded)]);
        $now = CarbonImmutable::now();
        $upcoming = $booking->status === BookingStatus::Confirmed && $booking->ends_at->greaterThan($now);

        return view('account.trip', [
            'trip' => $booking,
            'cover' => $this->cover($booking, $catalog),
            'upcoming' => $upcoming,
            'refund' => $upcoming && $booking->starts_at->greaterThan($now) ? $policy->preview($booking, $now) : null,
            'cancelReasons' => CancelReasons::OPTIONS,
            'hasReceipt' => app(ReceiptService::class)->isAvailable($booking),
            'payment' => $booking->payments->last(),
            'complaintUntil' => ComplaintWindow::until($booking),
            'complaint' => $booking->complaint,
            'canReport' => $booking->complaint === null && ComplaintWindow::isOpen($booking, $now),
            'tripRan' => ComplaintWindow::tripRan($booking, $now),
            'categories' => ComplaintCategory::options(),
            'maxPhotos' => BookingComplaint::MAX_PHOTOS,
            // 8.5: while the trip runs (start → end), what can be added now (the card says why not after the cut-off).
            'extend' => $booking->status === BookingStatus::Confirmed && $booking->starts_at->lessThanOrEqualTo($now) && $booking->ends_at->greaterThan($now)
                ? app(TripExtensionService::class)->options($booking, $now) : null,
            'openExtension' => $booking->extensions()->holding($now)->latest('id')->first(),
        ]);
    }

    /** The receipt PDF of the guest's own paid trip (5.5). */
    public function receipt(Booking $booking, ReceiptService $receipts): Response
    {
        Gate::authorize('view', $booking);
        abort_unless($receipts->isAvailable($booking), 404);

        return $receipts->pdf($booking)->download($receipts->filename($booking));
    }

    /** "Cancel trip": the time is freed; the refund the policy gives is asked for and waits for the admin (D23). */
    public function cancel(CancelTripRequest $request, Booking $booking, CancelBooking $cancel): RedirectResponse
    {
        [, $refund] = $cancel->byGuest($booking, $request->user(), (string) $request->validated('reason'), $request->note(), (string) $request->validated('idempotency_key'));

        return redirect()->route('account.trips.show', $booking)->with('status', $refund ? 'cancelled-refund-requested' : 'cancelled');
    }

    /** The boat's cover from the public catalog, or the placeholder when the boat isn't listed any more. */
    private function cover(Booking $booking, PublicCatalog $catalog): string
    {
        return $catalog->yacht((string) $booking->boat?->slug)?->cover ?? PublicCatalog::PLACEHOLDER;
    }
}
