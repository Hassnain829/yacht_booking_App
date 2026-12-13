<?php

namespace App\Actions\Booking;

use App\Enums\BookingItemType;
use App\Enums\BookingStatus;
use App\Enums\ExtensionStatus;
use App\Enums\Payee;
use App\Enums\PaymentIntentStatus;
use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\BookingStatusHistory;
use App\Models\Payment;
use App\Notifications\TripExtended;
use App\Services\LedgerService;
use App\Services\Payments\SavedCards;
use App\Services\SettingsService;
use App\Services\TripExtensionService;
use App\Support\Payments\Intent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * The provider says what happened to an extension's payment (PLAN §7.9, 8.5) — its webhook, or our server asking
 * it; never the browser. ConfirmPaidBooking hands `kind = extension` payments here. Idempotent.
 *
 * A success, in one transaction (payment → booking → extension locked): the extension becomes paid, the booking's
 * end, hours and totals move, its lines are added (`booking_extension_id`), a history line is written, our captain's
 * pay grows by their rate for the extra hours and the owner's earnings are written (LedgerService). A payment that
 * arrived after the hold ran out confirms only if the time is still free; otherwise the extension stays expired and
 * the admin is asked to refund it. After the commit: the guest (receipt + updated .ics), the captain, the owner and
 * the team are told.
 */
class ConfirmPaidExtension
{
    public function __construct(
        private TripExtensionService $extensions,
        private LedgerService $ledger,
        private SavedCards $cards,
        private SettingsService $settings,
    ) {}

    public function handle(Payment $payment, Intent $intent): Booking
    {
        $confirmed = null;
        $booking = DB::transaction(function () use ($payment, $intent, &$confirmed) {
            $payment = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $booking = Booking::query()->whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
            $extension = BookingExtension::query()->where('payment_id', $payment->getKey())->lockForUpdate()->first();
            if ($payment->status === PaymentIntentStatus::Succeeded) {
                return $booking; // already handled
            }
            if ($intent->status !== PaymentIntentStatus::Succeeded) {
                $payment->forceFill([
                    'status' => $intent->status,
                    'failure_code' => $intent->failureCode,
                    'failure_message' => $intent->failureMessage === null ? null : mb_substr($intent->failureMessage, 0, 255),
                ])->save();

                return $booking;
            }

            $payment->forceFill([
                'status' => PaymentIntentStatus::Succeeded,
                'amount_cents' => $intent->amountCents,
                'provider_charge_id' => $intent->chargeId,
                'card_brand' => $intent->cardBrand === null ? null : mb_substr($intent->cardBrand, 0, 20),
                'card_last4' => $intent->cardLast4,
                'provider_payment_method_id' => $intent->paymentMethodId ?? $payment->provider_payment_method_id,
                'fee_cents' => $intent->feeCents ?? $payment->fee_cents,
                'failure_code' => null,
                'failure_message' => null,
                'paid_at' => now(),
            ])->save();
            if ($payment->save_card && $intent->card() !== null && $payment->user !== null) {
                $this->cards->remember($payment->user, $intent->card());
            }
            $booking->forceFill(['amount_paid_cents' => $booking->amount_paid_cents + $intent->amountCents])->save();

            $card = $intent->cardLast4 ? ' ('.ucfirst((string) $intent->cardBrand).' •••• '.$intent->cardLast4.')' : '';
            $usable = $extension !== null && $booking->status === BookingStatus::Confirmed
                && ($extension->status === ExtensionStatus::Hold || $extension->status === ExtensionStatus::Expired)
                && $booking->ends_at->equalTo($extension->old_ends_at)
                && ($extension->isHolding() || $this->extensions->stillFree($extension, $booking));
            if (! $usable) {
                if ($extension?->status === ExtensionStatus::Hold) {
                    $extension->forceFill(['status' => ExtensionStatus::Expired])->save();
                }
                $booking->forceFill(['admin_notes' => trim(($booking->admin_notes ?? '')."\nExtension paid".$card.' after its time was no longer free: refund the guest '.money($intent->amountCents, 'always').'.')])->save();

                return $booking;
            }

            $this->apply($booking, $extension, $card);
            $confirmed = $extension;

            return $booking;
        });

        if ($confirmed !== null) {
            $this->notify($booking, $confirmed);
        }

        return $booking;
    }

    private function apply(Booking $booking, BookingExtension $extension, string $card): void
    {
        $oldHours = max(1, (int) $booking->hours);
        $extension->forceFill(['status' => ExtensionStatus::Paid, 'confirmed_at' => CarbonImmutable::now()])->save();

        $sort = (int) $booking->items()->max('sort') + 1;
        foreach ((array) $extension->lines as $line) {
            $booking->items()->forceCreate([
                'booking_extension_id' => $extension->getKey(),
                'type' => BookingItemType::from($line['type']),
                'label' => mb_substr((string) $line['label'], 0, 120),
                'description' => mb_substr((string) $line['description'], 0, 255),
                'quantity' => (int) $line['quantity'],
                'unit_amount_cents' => (int) $line['unit_amount_cents'],
                'amount_cents' => (int) $line['amount_cents'],
                'payee' => Payee::from($line['payee']),
                'sort' => $sort++,
            ]);
        }
        $booking->unsetRelation('items');

        $booking->forceFill([
            'ends_at' => $extension->new_ends_at,
            'hours' => $oldHours + $extension->hours,
            'subtotal_cents' => $booking->subtotal_cents + $extension->subtotal_cents,
            'tax_cents' => $booking->tax_cents + $extension->tax_cents,
            'gratuity_cents' => $booking->gratuity_cents + $extension->gratuity_cents,
            'total_cents' => $booking->total_cents + $extension->total_cents,
            // Our captain: their fixed pay for the trip grows by the same hourly pay (8.4, written when the trip runs).
            'captain_pay_cents' => $booking->captain_pay_cents === null ? null
                : $booking->captain_pay_cents + (int) round($booking->captain_pay_cents * $extension->hours / $oldHours),
        ])->save();

        (new BookingStatusHistory)->forceFill([
            'booking_id' => $booking->getKey(),
            'from_status' => $booking->status->value,
            'to_status' => $booking->status->value,
            'actor_id' => $extension->requested_by,
            'note' => mb_substr("Extended by {$extension->hours} ".($extension->hours === 1 ? 'hour' : 'hours').', now ends '
                .$extension->new_ends_at->setTimezone(config('app.display_timezone'))->format('g:i A').'. Paid '.money($extension->total_cents, 'always').$card.'.', 0, 500),
            'created_at' => now(),
        ])->save();

        $this->ledger->recordExtension($extension, $booking); // the owner's share (owner boats)
    }

    private function notify(Booking $booking, BookingExtension $extension): void
    {
        DB::afterCommit(function () use ($booking, $extension) {
            $booking->load(['boat.owner', 'captain.user']);
            if ($booking->contact_email) {
                Notification::route('mail', [$booking->contact_email => trim($booking->contact_first_name.' '.$booking->contact_last_name)])
                    ->notify(new TripExtended($booking, $extension, TripExtended::GUEST));
            }
            $booking->captain?->user?->notify(new TripExtended($booking, $extension, TripExtended::CAPTAIN));
            $booking->boat?->owner?->notify(new TripExtended($booking, $extension, TripExtended::OWNER));
            $business = (string) ($this->settings->all()['business_email'] ?? '');
            if ($business !== '') {
                Notification::route('mail', $business)->notify(new TripExtended($booking, $extension, TripExtended::TEAM));
            }
        });
    }
}
