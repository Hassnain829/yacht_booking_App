<?php

namespace App\Services;

use App\Enums\BoatOwnership;
use App\Enums\ComplaintCategory;
use App\Enums\ComplaintResolution;
use App\Enums\ComplaintStatus;
use App\Enums\RefundReason;
use App\Exceptions\InvalidUploadException;
use App\Models\Booking;
use App\Models\BookingComplaint;
use App\Models\Refund;
use App\Models\User;
use App\Notifications\CaptainPayChanged;
use App\Notifications\ComplaintOpened;
use App\Notifications\ComplaintReceived;
use App\Notifications\ComplaintResolved;
use App\Notifications\NewComplaint;
use App\Support\Booking\ComplaintWindow;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guests' problem reports (PLAN §7.6, 7.4) — the only way a report is opened, answered or decided.
 *
 *  - open: the guest's own trip, after it ran and within the complaint window, once per trip. Under the booking's
 *    row lock (the lock the 72-hour release takes), the trip's owner earnings go on hold in the same transaction.
 *    The owner (no guest contact details), the business and the guest are emailed.
 *  - respond: the boat's owner answers once, while the report is open.
 *  - resolve (the admin; a reason + the password, audit-logged): no action, a deduction from the owner (up to the
 *    trip's earnings), a refund to the guest (RefundService, sent after the commit), both, or reject. The held
 *    earnings go back to pending and are released with any deduction — at once, or by `ledger:release`.
 */
final class ComplaintService
{
    public const REJECT = 'reject';

    public function __construct(
        private LedgerService $ledger,
        private RefundService $refunds,
        private MediaService $media,
        private AuditService $audit,
    ) {}

    /**
     * @param  list<UploadedFile>  $photos  checked by the FormRequest (SafeUpload), stored on the private disk
     *
     * @throws ValidationException on `report` (already reported / window closed) or `photos`
     */
    public function open(Booking $booking, User $guest, ComplaintCategory $category, string $description, array $photos): BookingComplaint
    {
        return DB::transaction(function () use ($booking, $guest, $category, $description, $photos) {
            $booking = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($booking->customer_id !== null && $booking->customer_id === $guest->getKey(), 404);
            if (BookingComplaint::query()->where('booking_id', $booking->getKey())->exists()) {
                throw ValidationException::withMessages(['report' => 'You already reported a problem with this trip. Our team is looking into it.']);
            }
            if (! ComplaintWindow::isOpen($booking)) {
                throw ValidationException::withMessages(['report' => 'Problems can be reported only after the trip, until '.ComplaintWindow::until($booking)->setTimezone(config('app.display_timezone'))->format('M j, g:i A').'.']);
            }

            $boat = $booking->boat;
            $complaint = (new BookingComplaint)->forceFill([
                'booking_id' => $booking->getKey(),
                'customer_id' => $guest->getKey(),
                'boat_id' => $boat?->getKey(),
                'owner_id' => $boat?->ownership === BoatOwnership::Owner ? $boat->owner_id : null,
                'category' => $category,
                'description' => $description,
                'status' => ComplaintStatus::Open,
                'opened_at' => CarbonImmutable::now(),
            ]);
            $complaint->save();
            $held = $this->ledger->holdForComplaint($complaint);
            $complaint->forceFill(['held_entries' => $held === [] ? null : $held])->save();

            try {
                foreach (array_slice($photos, 0, BookingComplaint::MAX_PHOTOS) as $photo) {
                    $this->media->addDocument($complaint, BookingComplaint::PHOTOS, $photo, $guest);
                }
            } catch (InvalidUploadException $exception) {
                throw ValidationException::withMessages(['photos' => $exception->reason()]);
            }

            $this->audit->record('complaint.opened', $booking, [], ['complaint' => $complaint->ulid, 'category' => $category->value, 'photos' => count($photos), 'held_entries' => count($held)], null, $guest);

            DB::afterCommit(function () use ($complaint) {
                $complaint->owner?->notify(new ComplaintOpened($complaint));
            });
            $this->refunds->notifyBusiness(new NewComplaint($complaint));
            $this->refunds->notifyGuest($booking, new ComplaintReceived($complaint));

            return $complaint;
        });
    }

    /**
     * The owner's side of the story — once, while the report is open.
     *
     * @throws ValidationException on `response`
     */
    public function respond(BookingComplaint $complaint, User $owner, string $response): BookingComplaint
    {
        return DB::transaction(function () use ($complaint, $owner, $response) {
            $complaint = BookingComplaint::query()->whereKey($complaint->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($complaint->owner_id !== null && $complaint->owner_id === $owner->getKey(), 404);
            if (! $complaint->isOpen()) {
                throw ValidationException::withMessages(['response' => 'Our team already decided this report.']);
            }
            if ($complaint->owner_response !== null) {
                throw ValidationException::withMessages(['response' => 'You already responded to this report.']);
            }
            $complaint->forceFill(['owner_response' => $response, 'owner_responded_at' => CarbonImmutable::now()])->save();
            $this->audit->record('complaint.owner_responded', $complaint->booking, [], ['complaint' => $complaint->ulid], null, $owner);

            return $complaint;
        });
    }

    /**
     * The admin's decision. `$outcome` is a ComplaintResolution value or self::REJECT; the amounts are used only
     * by the outcomes that take them.
     *
     * @throws ValidationException on the "sensitive" bag: `action` (decided already), `deduction`, `amount`
     */
    public function resolve(BookingComplaint $complaint, User $admin, string $outcome, int $deductionCents, int $refundCents, string $note, string $reason, int $captainDeductionCents = 0): BookingComplaint
    {
        $refund = null;
        $complaint = DB::transaction(function () use ($complaint, $admin, $outcome, $deductionCents, $refundCents, $note, $reason, $captainDeductionCents, &$refund) {
            $booking = Booking::query()->whereKey($complaint->booking_id)->lockForUpdate()->firstOrFail();
            $complaint = BookingComplaint::query()->whereKey($complaint->getKey())->lockForUpdate()->firstOrFail();
            if (! $complaint->isOpen()) {
                throw ValidationException::withMessages(['action' => 'This report was decided already.'])->errorBag('sensitive');
            }
            $resolution = $outcome === self::REJECT ? null : ComplaintResolution::from($outcome);

            $deduction = 0;
            if ($resolution?->deducts()) {
                $max = $complaint->owner_id === null ? 0 : $this->ledger->deductibleCents($booking);
                if ($max <= 0) {
                    throw ValidationException::withMessages(['deduction' => 'This trip has no owner earnings to deduct from.'])->errorBag('sensitive');
                }
                if ($deductionCents < 1 || $deductionCents > $max) {
                    throw ValidationException::withMessages(['deduction' => 'Deduct between $0.01 and '.Money::format($max, 'always').' (this trip\'s owner earnings).'])->errorBag('sensitive');
                }
                $deduction = $deductionCents;
            }
            // D29: a report about our captain can take a deduction from their pay for this trip (any outcome but reject).
            $captainDeduction = 0;
            if ($captainDeductionCents > 0) {
                $max = $resolution === null ? 0 : $this->ledger->captainDeductibleCents($booking);
                if ($resolution === null || $max <= 0) {
                    throw ValidationException::withMessages(['captain_deduction' => $resolution === null
                        ? 'A rejected report takes nothing from the captain.'
                        : 'This trip has no pay of our captain to deduct from.'])->errorBag('sensitive');
                }
                if ($captainDeductionCents > $max) {
                    throw ValidationException::withMessages(['captain_deduction' => 'Deduct at most '.Money::format($max, 'always').' (our captain\'s pay for this trip).'])->errorBag('sensitive');
                }
                $captainDeduction = $captainDeductionCents;
            }
            if ($resolution?->refunds()) {
                $refund = $this->refunds->open($booking, $admin, $refundCents, 0, RefundReason::Complaint, $note, 'complaint-'.$complaint->ulid.'-refund');
            }

            $complaint->forceFill([
                'status' => $resolution === null ? ComplaintStatus::Rejected : ComplaintStatus::Resolved,
                'resolution' => $resolution,
                'resolution_note' => $note,
                'deduction_cents' => $deduction,
                'captain_deduction_cents' => $captainDeduction,
                'refund_id' => $refund?->getKey(),
                'resolved_at' => CarbonImmutable::now(),
                'resolved_by' => $admin->getKey(),
            ])->save();
            if ($deduction > 0) {
                $this->ledger->deduct($complaint, $booking, $deduction, $admin, $note);
            }
            if ($captainDeduction > 0) {
                $entry = $this->ledger->deductCaptain($complaint, $booking, $captainDeduction, $admin, $note);
                DB::afterCommit(fn () => $entry->account?->notify(new CaptainPayChanged(CaptainPayChanged::DEDUCTED, -$captainDeduction, "Trip {$booking->reference}: {$note}")));
            }
            $this->ledger->releaseHold($complaint, $booking);

            $this->audit->record('complaint.resolved', $booking, ['status' => ComplaintStatus::Open->value], [
                'complaint' => $complaint->ulid,
                'status' => $complaint->status->value,
                'resolution' => $resolution?->value,
                'deduction_cents' => $deduction,
                'captain_deduction_cents' => $captainDeduction,
                'refund_cents' => $refund?->amount_cents ?? 0,
            ], $reason, $admin);

            DB::afterCommit(function () use ($complaint) {
                $complaint->owner?->notify(new ComplaintResolved($complaint, forOwner: true));
            });
            $this->refunds->notifyGuest($booking, new ComplaintResolved($complaint, forOwner: false));

            return $complaint;
        });

        if ($refund instanceof Refund) {
            $this->refunds->send($refund, notify: true);
        }

        return $complaint;
    }
}
