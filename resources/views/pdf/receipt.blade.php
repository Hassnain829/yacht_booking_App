{{--
    The receipt PDF (PLAN 5.5), rendered by dompdf (ReceiptService). Server-side only: this HTML becomes the PDF and is
    never sent to a browser, so the inline styles below aren't a CSP concern. DejaVu Sans has the •, – and — glyphs.
--}}
@php
    $start = $booking->starts_at->setTimezone($tz);
    $end = $booking->ends_at->setTimezone($tz);
    $issued = $payments->max('paid_at')?->setTimezone($tz) ?? $booking->created_at->setTimezone($tz);
    $card = fn ($payment) => $payment->card_last4 ? ucfirst((string) $payment->card_brand).' •••• '.$payment->card_last4 : 'Card';
    $harbor = $booking->boat?->harbor;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Receipt {{ $booking->reference }}</title>
    <style>
        @page { margin: 40px 50px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #0f1d33; line-height: 1.35; }
        h1 { font-size: 22px; margin: 0; color: #0a1a2f; }
        h2 { font-size: 10px; text-transform: uppercase; letter-spacing: 1.5px; color: #8a6a2f; margin: 16px 0 6px; }
        .muted { color: #5b6b82; }
        .small { font-size: 9px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 4px 0; vertical-align: top; }
        th { text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: 1px; color: #5b6b82; border-bottom: 1px solid #d9e0ea; }
        .right { text-align: right; }
        .lines td { border-bottom: 1px solid #eef1f6; }
        .total td { font-size: 12px; font-weight: bold; border-top: 2px solid #0a1a2f; padding-top: 7px; }
        .header td { padding: 0; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 10px; background: #e7f6ee; color: #136c43; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        .badge-cancelled { background: #fdecec; color: #a12b2b; }
        .box { background: #f4f6fa; padding: 8px 12px; border-radius: 6px; margin: 12px 0 0; }
        .footer { margin-top: 18px; border-top: 1px solid #d9e0ea; padding-top: 8px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <h1>{{ $business['name'] }}</h1>
                <div class="muted">{{ $business['office'] }}<br>{{ $business['phone'] }} · {{ $business['email'] }}</div>
            </td>
            <td class="right">
                <div style="font-size: 18px; font-weight: bold;">Receipt</div>
                <div>Booking <strong>{{ $booking->reference }}</strong></div>
                <div class="muted">Issued {{ $issued->format('M j, Y') }}</div>
                <div style="margin-top: 6px;"><span @class(['badge', 'badge-cancelled' => $booking->status === App\Enums\BookingStatus::Cancelled])>{{ $booking->status->label() }}</span></div>
            </td>
        </tr>
    </table>

    <h2>Billed to</h2>
    <div><strong>{{ trim($booking->contact_first_name.' '.$booking->contact_last_name) ?: 'Guest' }}</strong><br><span class="muted">{{ $booking->contact_email }}{{ $booking->contact_phone ? ' · '.$booking->contact_phone : '' }}</span></div>

    <h2>Trip</h2>
    <table>
        <tr>
            <td style="width: 50%;"><span class="muted small">YACHT</span><br>{{ $booking->boat?->title ?? 'Yacht' }}{{ $booking->experience ? ' · '.$booking->experience->name : '' }}</td>
            <td><span class="muted small">WHEN (CHICAGO TIME)</span><br>{{ $start->format('l, F j, Y') }}<br>{{ $start->format('g:i A') }} – {{ $end->format('g:i A') }} ({{ $booking->hours }} {{ Str::plural('hour', $booking->hours) }})</td>
        </tr>
        <tr>
            <td><span class="muted small">GUESTS</span><br>{{ $booking->guests }}</td>
            <td><span class="muted small">DEPARTURE</span><br>{{ $harbor?->name ?? 'Chicago, IL' }}</td>
        </tr>
    </table>

    <h2>Charges</h2>
    <table class="lines">
        <tr><th>Item</th><th class="right">Amount</th></tr>
        @foreach ($booking->items as $item)
            <tr>
                <td>{{ $item->label }}@if ($item->description)<br><span class="muted small">{{ $item->description }}</span>@endif</td>
                <td class="right">{{ $item->amount_cents < 0 ? '−'.money(-$item->amount_cents, 'always') : money($item->amount_cents, 'always') }}</td>
            </tr>
        @endforeach
        <tr class="total"><td>Total</td><td class="right">{{ money($booking->total_cents, 'always') }}</td></tr>
    </table>

    <h2>Payments</h2>
    <table class="lines">
        <tr><th>Date</th><th>Method</th><th class="right">Amount</th></tr>
        @foreach ($payments as $payment)
            <tr><td>{{ ($payment->paid_at ?? $payment->created_at)->setTimezone($tz)->format('M j, Y g:i A') }}</td><td>{{ $card($payment) }}</td><td class="right">{{ money($payment->amount_cents, 'always') }}</td></tr>
        @endforeach
        @foreach ($refunds as $refund)
            <tr><td>{{ ($refund->refunded_at ?? $refund->updated_at)->setTimezone($tz)->format('M j, Y g:i A') }}</td><td>Refund to card</td><td class="right">−{{ money($refund->amount_cents, 'always') }}</td></tr>
        @endforeach
        <tr class="total"><td colspan="2">{{ $refunded > 0 ? 'Net paid' : 'Paid in full' }}</td><td class="right">{{ money($paid - $refunded, 'always') }}</td></tr>
    </table>

    @if ($refunded > 0)
        <p class="box small">{{ money($refunded, 'always') }} was refunded to the card it was paid with. The card processing fee isn't refundable.</p>
    @endif

    <div class="footer small muted">
        Thank you for sailing with {{ $business['name'] }}. Questions about this receipt? Call {{ $business['phone'] }} or email {{ $business['email'] }} with booking {{ $booking->reference }}.
        Taxes are included in the charges above. {{ $business['domain'] }}
    </div>
</body>
</html>
