@extends('layouts.admin', ['title' => 'Payments', 'active' => 'payments'])

{{--
    Admin → Payments (PLAN 5.5): card payments, refunds and disputes from the database (the Phase 1 demo is gone),
    this month's money and a CSV export of the filtered list. Read only: refunds are decided on the booking's page.
--}}
@php
    $select = 'rounded-xl border border-navy-200 bg-white px-3 py-2.5 text-sm text-navy-900 focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100';
    $tz = config('app.display_timezone');
    $tabs = ['payments' => ['Payments', null], 'refunds' => ['Refunds', $counts['refunds'] ? $counts['refunds'].' to approve' : null], 'disputes' => ['Disputes', $counts['disputes'] ? $counts['disputes'].' open' : null]];
    $guest = fn ($booking) => $booking ? (trim($booking->contact_first_name.' '.$booking->contact_last_name) ?: '—') : '—';
    $query = array_filter(['tab' => $tab, ...$filters], fn ($value) => $value !== null && $value !== '');
@endphp

@section('content')
    <x-admin.page-header title="Payments" description="Card payments, refunds and disputes. Refunds are approved and sent from each booking's page.">
        <x-slot:actions><x-button :href="route('admin.payments.export', $query)" variant="outline" icon-left="download">Export CSV</x-button></x-slot:actions>
    </x-admin.page-header>

    <x-admin.guide class="mt-6" :steps="[
        'Guests pay in full at checkout; each card payment is listed here with its card fee. Click a row to open its booking.',
        'Refunds are never sent from here: a guest’s online cancellation asks for one, and you approve or decline it on the booking’s page.',
        'If a guest’s bank disputes a payment, it shows under Disputes and on the booking. Answer it in the Stripe dashboard before the evidence date.',
        'Export CSV downloads the list as it is filtered, for your accountant.',
    ]" />

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.stat label="Collected in {{ $month['label'] }}" :value="money($month['collected'], 'always')" note="Card payments that went through" icon="credit-card" tone="dark" />
        <x-admin.stat label="Refunded" :value="money($month['refunded'], 'always')" note="Back to guests' cards this month" icon="undo-2" />
        <x-admin.stat label="Net" :value="money($month['net'], 'always')" note="Collected less refunds" icon="trending-up" />
        <x-admin.stat label="Card fees" :value="money($month['fees'], 'always')" :note="$month['estimated'] ? 'Some are estimated (2.9% + 30¢)' : 'As reported by Stripe'" icon="percent" />
    </div>

    <nav class="no-scrollbar mt-6 flex gap-1 overflow-x-auto rounded-full bg-white p-1 text-xs font-bold shadow-xs ring-1 ring-navy-100 sm:inline-flex" aria-label="Show">
        @foreach ($tabs as $key => [$label, $badge])
            <a href="{{ route('admin.payments.index', ['tab' => $key]) }}" @class(['inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-4 py-2', 'bg-navy-950 text-white' => $tab === $key, 'text-navy-500 hover:text-navy-950' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }}@if ($badge)<span class="rounded-full bg-brass-400 px-1.5 py-0.5 text-[10px] text-navy-950">{{ $badge }}</span>@endif
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('admin.payments.index') }}" class="mt-4 flex flex-wrap items-end gap-3 rounded-2xl bg-white p-4 shadow-xs ring-1 ring-navy-100" role="search">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="relative min-w-[14rem] flex-1">
            <label for="filter-q" class="sr-only">Search</label>
            <i data-lucide="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-navy-400"></i>
            <input id="filter-q" name="q" type="search" maxlength="60" value="{{ $filters['q'] }}" placeholder="{{ $tab === 'payments' ? 'CYB-…, guest or card last 4' : 'CYB-… or guest' }}" class="{{ $select }} w-full pl-10">
        </div>
        @if ($tab === 'payments')
            <label class="sr-only" for="filter-state">State</label>
            <select id="filter-state" name="state" class="{{ $select }}">
                <option value="">Every payment</option>
                @foreach ($paymentStates as $value => $label)
                    <option value="{{ $value }}" @selected($filters['state'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        @elseif ($tab === 'refunds')
            <label class="sr-only" for="filter-status">Status</label>
            <select id="filter-status" name="status" class="{{ $select }}">
                <option value="">Any status</option>
                @foreach ($refundStatuses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <label class="sr-only" for="filter-reason">Reason</label>
            <select id="filter-reason" name="reason" class="{{ $select }}">
                <option value="">Any reason</option>
                @foreach ($refundReasons as $value => $label)
                    <option value="{{ $value }}" @selected($filters['reason'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        @else
            <label class="sr-only" for="filter-dispute">State</label>
            <select id="filter-dispute" name="state" class="{{ $select }}">
                <option value="">Open and closed</option>
                <option value="open" @selected($filters['state'] === 'open')>Open</option>
                <option value="closed" @selected($filters['state'] === 'closed')>Closed</option>
            </select>
        @endif
        <x-button type="submit" variant="dark">Filter</x-button>
        @if ($filters['q'] !== '' || $filters['state'] || $filters['status'] || $filters['reason'])
            <a href="{{ route('admin.payments.index', ['tab' => $tab]) }}" class="px-2 py-2.5 text-sm font-bold text-navy-500 hover:text-navy-950">Clear</a>
        @endif
    </form>

    <x-admin.card flush class="mt-6">
        @if ($records->isEmpty())
            @php
                $filtered = $filters['q'] !== '' || $filters['state'] || $filters['status'] || $filters['reason'];
            @endphp
            <x-admin.empty-state
                :icon="$filtered ? 'search-x' : ['payments' => 'credit-card', 'refunds' => 'undo-2', 'disputes' => 'shield-check'][$tab]"
                :title="$filtered ? 'Nothing matches these filters' : ['payments' => 'No card payments yet', 'refunds' => 'No refunds yet', 'disputes' => 'No disputes — good news'][$tab]"
                :text="$filtered ? 'Try another search, or clear the filters.' : ['payments' => 'Each checkout payment shows here with its card, fee and status.', 'refunds' => 'Refunds are sent and approved from each booking’s page; they are listed here.', 'disputes' => 'If a guest’s bank disputes a payment, Stripe tells us and it shows here and on the booking.'][$tab]"
                :clear="$filtered ? route('admin.payments.index', ['tab' => $tab]) : null" />
        @elseif ($tab === 'refunds')
            <x-admin.table>
                <x-slot:head>
                    <x-admin.sort column="date" label="Asked / made" :sort="$sort" :dir="$dir" />
                    <th scope="col">Booking</th>
                    <th scope="col">Guest</th>
                    <th scope="col">Reason</th>
                    <th scope="col">Status</th>
                    <th scope="col">Decided by</th>
                    <x-admin.sort column="amount" label="Amount" :sort="$sort" :dir="$dir" />
                </x-slot:head>
                @foreach ($records as $r)
                    <tr @if ($r->booking) data-href="{{ route('admin.bookings.show', $r->booking->reference) }}" @endif>
                        <td class="whitespace-nowrap">{{ $r->created_at->setTimezone($tz)->format('M j, g:i A') }}</td>
                        <td>@if ($r->booking)<a href="{{ route('admin.bookings.show', $r->booking->reference) }}" class="font-mono text-xs font-bold text-navy-950 hover:underline">{{ $r->booking->reference }}</a>@endif</td>
                        <td>{{ $guest($r->booking) }}</td>
                        <td>{{ $r->reason->label() }}@if ($r->policy_pct !== null)<span class="block text-[11px] text-navy-400">Policy {{ $r->policy_pct }}%{{ $r->fee_cents > 0 ? ' · fee '.money($r->fee_cents, 'always').' kept' : '' }}</span>@endif</td>
                        <td><x-admin.pill :tone="$r->status->tone()">{{ $r->status->label() }}</x-admin.pill>@if ($r->failure_reason)<span class="mt-1 block max-w-[14rem] text-[11px] text-red-600">{{ $r->failure_reason }}</span>@endif</td>
                        <td class="whitespace-nowrap">{{ $r->decider?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap text-right font-bold text-navy-950">{{ money($r->amount_cents, 'always') }}</td>
                    </tr>
                @endforeach
            </x-admin.table>
        @elseif ($tab === 'disputes')
            <x-admin.table>
                <x-slot:head><th scope="col">Opened</th><th scope="col">Booking</th><th scope="col">Reason</th><th scope="col">Status</th><th scope="col">Evidence due</th><th scope="col" class="text-right">Amount</th></x-slot:head>
                @foreach ($records as $d)
                    <tr @if ($d->booking) data-href="{{ route('admin.bookings.show', $d->booking->reference) }}" @endif>
                        <td class="whitespace-nowrap">{{ $d->created_at->setTimezone($tz)->format('M j, Y') }}</td>
                        <td>@if ($d->booking)<a href="{{ route('admin.bookings.show', $d->booking->reference) }}" class="font-mono text-xs font-bold text-navy-950 hover:underline">{{ $d->booking->reference }}</a>@else<span class="text-navy-300">—</span>@endif</td>
                        <td>{{ ucfirst(str_replace('_', ' ', (string) $d->reason)) }}</td>
                        <td><x-admin.pill :tone="$d->isOpen() ? 'danger' : 'muted'">{{ $d->statusLabel() }}</x-admin.pill></td>
                        <td class="whitespace-nowrap">{{ $d->isOpen() ? ($d->evidence_due_by?->setTimezone($tz)->format('M j, g:i A') ?? '—') : '—' }}</td>
                        <td class="whitespace-nowrap text-right font-bold text-navy-950">{{ money($d->amount_cents, 'always') }}</td>
                    </tr>
                @endforeach
            </x-admin.table>
        @else
            <x-admin.table>
                <x-slot:head>
                    <x-admin.sort column="date" label="When" :sort="$sort" :dir="$dir" />
                    <th scope="col">Booking</th>
                    <th scope="col">Guest</th>
                    <th scope="col">Card</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-right">Card fee</th>
                    <x-admin.sort column="amount" label="Amount" :sort="$sort" :dir="$dir" />
                </x-slot:head>
                @foreach ($records as $p)
                    @php([$state, $tone] = App\Http\Controllers\Admin\PaymentController::state($p))
                    <tr @if ($p->booking) data-href="{{ route('admin.bookings.show', $p->booking->reference) }}" @endif>
                        <td class="whitespace-nowrap">{{ ($p->paid_at ?? $p->created_at)->setTimezone($tz)->format('M j, g:i A') }}</td>
                        <td>@if ($p->booking)<a href="{{ route('admin.bookings.show', $p->booking->reference) }}" class="font-mono text-xs font-bold text-navy-950 hover:underline">{{ $p->booking->reference }}</a>@endif</td>
                        <td>{{ $guest($p->booking) }}</td>
                        <td class="whitespace-nowrap">{{ $p->card_last4 ? ucfirst((string) $p->card_brand).' •••• '.$p->card_last4 : '—' }}<span class="block text-[11px] text-navy-400">{{ ucfirst($p->provider) }}</span></td>
                        <td><x-admin.pill :tone="$tone">{{ $state }}</x-admin.pill>@if ($p->failure_message && $p->status !== App\Enums\PaymentIntentStatus::Succeeded)<span class="mt-1 block max-w-[14rem] text-[11px] text-red-600">{{ $p->failure_message }}</span>@endif</td>
                        <td class="whitespace-nowrap text-right text-navy-500">@if ($p->status === App\Enums\PaymentIntentStatus::Succeeded){{ money($p->fee_cents ?? App\Services\CancellationPolicyService::estimateFee($p->amount_cents), 'always') }}{{ $p->fee_cents === null ? '*' : '' }}@else—@endif</td>
                        <td class="whitespace-nowrap text-right font-bold text-navy-950">{{ money($p->amount_cents, 'always') }}@if ($p->amount_refunded_cents > 0)<span class="block text-[11px] font-semibold text-red-600">−{{ money($p->amount_refunded_cents, 'always') }} refunded</span>@endif</td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>
    @if ($tab === 'payments')
        <p class="mt-3 text-xs text-navy-400">* Estimated card fee (2.9% + 30¢) until Stripe reports the real one.</p>
    @endif
    <x-admin.pagination :paginator="$records" />
@endsection
