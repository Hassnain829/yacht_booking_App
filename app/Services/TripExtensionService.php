<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\CaptainSource;
use App\Enums\ExtensionStatus;
use App\Enums\PaymentIntentStatus;
use App\Enums\PaymentStatus;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\Captain;
use App\Models\CustomerPaymentMethod;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\SavedCards;
use App\Support\Payments\Intent;
use App\Support\Pricing\QuoteLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Trip extensions (PLAN §7.9, D20, R14–R17, 8.5) — the only writer of `booking_extensions` (ConfirmPaidExtension
 * confirms them).
 *
 * The guest may extend only while their confirmed, paid trip is running and until Settings → extension cut-off
 * (30 min) before it ends, on a boat with "Allow trip extensions" on. The options are whole hours (R14), as many as
 * fit before the smallest of:
 *  - the boat's next booking, hold or block (+ its buffer) — AvailabilityService::busyIntervals(), so a trip another
 *    guest booked right after this one always wins: the guest only sees "available until 9:00 PM";
 *  - our captain's next trip or day off (+ the turnaround) — AvailabilityService::captainBusyIntervals();
 *  - Settings → the longest trip (8 h).
 * (Boats have start times, not opening hours, since 4.2, so there is no closing time to check.)
 *
 * The hold runs under the same locks as everything that takes this boat's or captain's time — the captain row, then
 * the boat row (HoldTrip's lock), then the booking — and checks everything again inside them: two guests, or a new
 * booking and an extension, can never get the same time. While waiting for payment the extra time is busy for
 * everyone (AvailabilityService counts holding extensions). One open hold per trip: picking another option cancels
 * the earlier one. The price is QuoteService::extension() (the booking's snapshot); the payment is its own
 * (`payments.kind = extension`), and only the provider's word confirms it (ConfirmPaidExtension).
 */
class TripExtensionService
{
    public function __construct(
        private AvailabilityService $availability,
        private QuoteService $quotes,
        private SettingsService $settings,
        private PaymentGateway $gateway,
        private SavedCards $cards,
    ) {}

    /**
     * What the guest may add now.
     *
     * @return array{available: bool, reason: ?string, options: list<array{hours: int, ends_at: CarbonImmutable, total_cents: int}>, cutoff_at: ?CarbonImmutable}
     */
    public function options(Booking $booking, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $booking->loadMissing('boat');
        $cutoffAt = $booking->ends_at->subMinutes($this->cutoffMinutes());
        $refuse = fn (string $reason) => ['available' => false, 'reason' => $reason, 'options' => [], 'cutoff_at' => $cutoffAt];

        $reason = $this->whyNot($booking, $now);
        if ($reason !== null) {
            return $refuse($reason);
        }
        $hours = $this->freeHours($booking, $booking->boat);
        if ($hours < 1) {
            return $refuse('The yacht or your captain is booked right after your trip, so it can\'t be extended. Please ask your captain or call us.');
        }

        $options = [];
        for ($h = 1; $h <= $hours; $h++) {
            $options[] = ['hours' => $h, 'ends_at' => $booking->ends_at->addHours($h), 'total_cents' => $this->quotes->extension((array) $booking->pricing_snapshot, $h)->totalCents];
        }

        return ['available' => true, 'reason' => null, 'options' => $options, 'cutoff_at' => $cutoffAt];
    }

    /**
     * The guest picks an option: an extension hold, under the locks, everything checked again. The same key returns
     * the same hold; an earlier open hold on this trip is cancelled.
     *
     * @throws ValidationException on `hours`
     */
    public function hold(Booking $booking, User $guest, int $hours, string $idempotencyKey): BookingExtension
    {
        $existing = BookingExtension::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            if ($existing->booking_id !== $booking->getKey() || $existing->hours !== $hours) {
                throw ValidationException::withMessages(['hours' => 'This request was already sent with other details. Please refresh the page.']);
            }

            return $existing;
        }

        [$extension, $cancelled] = DB::transaction(function () use ($booking, $guest, $hours, $idempotencyKey) {
            $now = CarbonImmutable::now();
            if ($booking->captain_id !== null) {
                Captain::withTrashed()->whereKey($booking->captain_id)->lockForUpdate()->first(); // lock order: captain → boat → booking
            }
            $boat = Boat::withTrashed()->whereKey($booking->boat_id)->lockForUpdate()->firstOrFail();
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            $locked->setRelation('boat', $boat);
            if ($locked->captain_id !== $booking->captain_id) {
                throw ValidationException::withMessages(['hours' => 'Your trip just changed. Please refresh the page and try again.']);
            }

            // The guest's earlier choice on this trip is let go first: its time is free for this one.
            $cancelled = BookingExtension::query()->where('booking_id', $locked->getKey())->where('status', ExtensionStatus::Hold)->lockForUpdate()->get();
            foreach ($cancelled as $old) {
                $old->forceFill(['status' => ExtensionStatus::Cancelled])->save();
            }

            $reason = $this->whyNot($locked, $now);
            $free = $reason === null ? $this->freeHours($locked, $boat) : 0;
            if ($reason !== null || $hours < 1 || $hours > $free) {
                throw ValidationException::withMessages(['hours' => $reason ?? ($free < 1
                    ? 'The yacht or your captain is booked right after your trip, so it can\'t be extended any more.'
                    : 'That much extra time isn\'t free any more. You can add up to '.$free.' '.($free === 1 ? 'hour' : 'hours').'.')]);
            }

            $quote = $this->quotes->extension((array) $locked->pricing_snapshot, $hours);
            $extension = (new BookingExtension)->forceFill([
                'booking_id' => $locked->getKey(),
                'hours' => $hours,
                'old_ends_at' => $locked->ends_at,
                'new_ends_at' => $locked->ends_at->addHours($hours),
                'status' => ExtensionStatus::Hold,
                'hold_expires_at' => $now->addMinutes(max(1, (int) $this->settings->get('extension_hold_minutes', 10))),
                'subtotal_cents' => $quote->subtotalCents,
                'tax_cents' => $quote->taxCents,
                'gratuity_cents' => $quote->gratuityCents,
                'total_cents' => $quote->totalCents,
                'lines' => array_map(fn (QuoteLine $line) => $line->toArray() + ['payee' => $line->payee->value], $quote->items()),
                'idempotency_key' => $idempotencyKey,
                'requested_by' => $guest->getKey(),
            ]);
            $extension->save();

            return [$extension, $cancelled];
        });

        foreach ($cancelled as $old) {
            $this->cancelOpenPayment($old);
        }

        return $extension;
    }

    /**
     * "Pay" on the extension page: the payment for the hold's total (created once; the same click again returns it),
     * with the guest's saved card or a new one.
     *
     * @return array{0: Payment, 1: Intent}
     *
     * @throws ValidationException on `extension` when the hold ran out or was replaced
     */
    public function preparePayment(BookingExtension $extension, User $guest, ?CustomerPaymentMethod $card, bool $saveCard, string $idempotencyKey): array
    {
        return DB::transaction(function () use ($extension, $guest, $card, $saveCard, $idempotencyKey) {
            $extension = BookingExtension::query()->whereKey($extension->getKey())->lockForUpdate()->firstOrFail();
            if (! $extension->isHolding()) {
                throw ValidationException::withMessages(['extension' => 'This extension isn\'t waiting for payment any more. Go back to your trip and pick the extra time again.']);
            }
            $booking = $extension->booking;
            $customerId = $this->cards->customerId($guest);
            $fields = ['provider_payment_method_id' => $card?->provider_payment_method_id, 'save_card' => $card === null && $saveCard];

            $payment = $extension->payment_id === null ? null : Payment::query()->whereKey($extension->payment_id)->lockForUpdate()->first();
            if ($payment !== null && $payment->status->isOpen()) {
                $payment->forceFill($fields);
                if ($payment->isDirty()) {
                    $payment->save();

                    return [$payment, $this->gateway->updateIntent($payment, $customerId)];
                }

                return [$payment, $this->gateway->retrieve($payment)];
            }

            $payment = (new Payment)->forceFill([
                'booking_id' => $booking->getKey(),
                'user_id' => $guest->getKey(),
                'provider' => $this->gateway->name(),
                'kind' => 'extension',
                'amount_cents' => $extension->total_cents,
                'currency' => config('payments.currency', 'usd'),
                'status' => PaymentIntentStatus::RequiresPayment,
                'idempotency_key' => 'extension-'.$extension->ulid.'-'.substr(hash('sha256', $idempotencyKey), 0, 16),
                ...$fields,
            ]);
            $payment->save();
            $intent = $this->gateway->createIntent($payment, $booking, $customerId);
            $payment->forceFill(['provider_intent_id' => $intent->id])->save();
            $extension->forceFill(['payment_id' => $payment->getKey()])->save();

            return [$payment, $intent];
        });
    }

    /**
     * Holds past their time become expired and their open payments are cancelled (`bookings:expire-holds`). Their
     * time is free already: AvailabilityService only counts holds that haven't run out.
     *
     * @return int holds expired
     */
    public function expireHolds(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $done = 0;
        foreach (BookingExtension::query()->where('status', ExtensionStatus::Hold)->where('hold_expires_at', '<=', $now)->pluck('id') as $id) {
            $extension = DB::transaction(function () use ($id, $now) {
                $extension = BookingExtension::query()->whereKey($id)->lockForUpdate()->first();
                if ($extension === null || $extension->status !== ExtensionStatus::Hold || $extension->hold_expires_at->greaterThan($now)) {
                    return null;
                }
                $extension->forceFill(['status' => ExtensionStatus::Expired])->save();

                return $extension;
            });
            if ($extension !== null) {
                $this->cancelOpenPayment($extension);
                $done++;
            }
        }

        return $done;
    }

    /** Whether the hours of a hold are still free (a payment that arrived after the hold ran out). */
    public function stillFree(BookingExtension $extension, Booking $booking): bool
    {
        $booking->loadMissing('boat');

        return $booking->ends_at->equalTo($extension->old_ends_at) && $booking->boat !== null
            && $this->freeHours($booking, $booking->boat, ignoreHoldOf: true) >= $extension->hours;
    }

    public function cutoffMinutes(): int
    {
        return max(0, (int) $this->settings->get('extension_cutoff_minutes', 30));
    }

    /** Why this trip can't be extended now (null = it can). */
    private function whyNot(Booking $booking, CarbonImmutable $now): ?string
    {
        $boat = $booking->boat;

        return match (true) {
            $booking->status !== BookingStatus::Confirmed || $booking->payment_status !== PaymentStatus::Paid => 'Only a confirmed, paid trip can be extended.',
            $boat === null || ! $boat->extensions_enabled => 'Extensions aren\'t offered on this yacht.',
            $booking->starts_at->greaterThan($now) => 'You can extend your trip once it has started. To change the hours before, please call us.',
            $now->greaterThanOrEqualTo($booking->ends_at->subMinutes($this->cutoffMinutes())) => 'Trips can be extended until '.$this->cutoffMinutes().' minutes before they end.',
            default => null,
        };
    }

    /**
     * Whole hours free after the trip's end, for the boat and our captain, up to the longest trip. The booking's own
     * holds don't count against it (they are its own time).
     */
    private function freeHours(Booking $booking, Boat $boat, bool $ignoreHoldOf = true): int
    {
        $max = max(0, (int) $this->settings->get('extension_max_trip_hours', 8) - (int) $booking->hours);
        if ($max < 1) {
            return 0;
        }
        $from = $booking->ends_at;
        $to = $from->addHours($max);
        $limit = $to;
        foreach ($this->availability->busyIntervals($boat, $from, $to, $ignoreHoldOf ? $booking : null) as $interval) {
            if ($interval['ends_at']->greaterThan($from) && $interval['starts_at']->lessThan($limit)) {
                $limit = $interval['starts_at']->max($from);
            }
        }
        if ($booking->captain_id !== null && $booking->captain_source === CaptainSource::Platform) {
            $captain = Captain::withTrashed()->find($booking->captain_id);
            foreach ($captain === null ? [] : $this->availability->captainBusyIntervals($captain, $from, $to, $booking) as $interval) {
                if ($interval['ends_at']->greaterThan($from) && $interval['starts_at']->lessThan($limit)) {
                    $limit = $interval['starts_at']->max($from);
                }
            }
        }

        return min($max, intdiv((int) $from->diffInMinutes($limit, true), 60));
    }

    private function cancelOpenPayment(BookingExtension $extension): void
    {
        $payment = $extension->payment_id === null ? null : Payment::query()->find($extension->payment_id);
        if ($payment !== null && $payment->status->isOpen() && $payment->status !== PaymentIntentStatus::Processing) {
            $this->gateway->cancel($payment);
            $payment->forceFill(['status' => PaymentIntentStatus::Canceled])->save();
        }
    }
}
