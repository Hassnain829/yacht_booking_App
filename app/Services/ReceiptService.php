<?php

namespace App\Services;

use App\Enums\PaymentIntentStatus;
use App\Enums\RefundStatus;
use App\Models\Booking;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;

/**
 * A booking's receipt (PLAN 5.5): a PDF of what the guest paid — the trip, every price line, the card payments and
 * the refunds that went back — for the guest (My trips) and the admin. Only for a booking that was paid.
 *
 * Rendered by dompdf from resources/views/pdf/receipt.blade.php. That HTML never reaches a browser (it becomes the
 * PDF on the server), so its inline styles aren't a CSP concern; remote files are off (dompdf's default).
 */
class ReceiptService
{
    public function isAvailable(Booking $booking): bool
    {
        return (int) $booking->amount_paid_cents > 0;
    }

    public function html(Booking $booking): string
    {
        $booking->loadMissing(['boat.harbor', 'experience', 'items', 'promoCode', 'payments', 'refunds']);
        $payments = $booking->payments->where('status', PaymentIntentStatus::Succeeded)->values();
        $refunds = $booking->refunds->where('status', RefundStatus::Succeeded)->values();

        return view('pdf.receipt', [
            'booking' => $booking,
            'payments' => $payments,
            'refunds' => $refunds,
            'paid' => (int) $payments->sum('amount_cents'),
            'refunded' => (int) $refunds->sum('amount_cents'),
            'business' => config('site.business'),
            'tz' => config('app.display_timezone'),
        ])->render();
    }

    public function pdf(Booking $booking): Document
    {
        return Pdf::loadHTML($this->html($booking))->setPaper('letter')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true]); // only the glyphs used: a small file
    }

    public function filename(Booking $booking): string
    {
        return "receipt-{$booking->reference}.pdf";
    }
}
