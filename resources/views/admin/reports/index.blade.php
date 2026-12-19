@extends('layouts.admin', ['title' => 'Reports', 'active' => 'reports'])

{{--
    Admin → Money → Reports (10.E; Admin\ReportController, App\Support\Admin\Reports): money and trips for a period —
    the numbers, a chart over time, and where the trips came from — with CSV downloads of the same period.
    Read only: nothing here changes data.
--}}
@php
    $money = $report['money'];
    $trips = $report['trips'];
    $chart = $report['chart'];
    $query = $period->query();
    $tripWord = $period->by === 'trip' ? 'running' : 'booked';
    $pill = 'inline-flex items-center rounded-full px-3.5 py-1.5 text-sm font-bold transition';
    $pillOn = $pill.' bg-navy-950 text-white';
    $pillOff = $pill.' bg-white text-navy-700 ring-1 ring-navy-200 hover:ring-navy-950';
    $field = 'rounded-xl border border-navy-200 bg-white px-3 py-2 text-sm text-navy-900 focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100';
    $rate = $trips['booked'] > 0 ? (int) round($trips['cancelled'] / $trips['booked'] * 100) : 0;
    $maxWeekday = max([1, ...array_column($report['weekdays'], 'trips')]);
    $chartW = 600;
    $chartH = 160;
    $count = count($chart['buckets']);
    $gap = $count > 40 ? 2 : 4;
    $barW = $count > 0 ? ($chartW - $gap * ($count - 1)) / $count : $chartW;
    $tiles = [
        'money' => [
            ['Card payments received', money($money['received'], 'never'), $changes['received'], $money['payments'].' '.Str::plural('payment', $money['payments']), 'credit-card'],
            ['Refunded', money($money['refunded'], 'never'), null, 'Back to guests’ cards', 'undo-2'],
            ['Net received', money($money['net'], 'never'), null, 'Received less refunds', 'wallet'],
            ['Our commission', money($money['commission'], 'never'), $changes['commission'], 'On charters, as the ledger counts it', 'hand-coins'],
        ],
        'trips' => [
            ['Trips '.$tripWord, $trips['booked'], $changes['booked'], $trips['kept'].' still on · '.$trips['cancelled'].' cancelled', 'calendar-check'],
            ['Cancelled', $rate.'%', null, $trips['cancelled'].' of '.$trips['booked'].' '.Str::plural('trip', $trips['booked']), 'calendar-x'],
            ['Guests', number_format($trips['guests']), null, number_format($trips['hours']).' hours on the water', 'users'],
            ['Trip value', money($trips['value'], 'never'), $changes['value'], 'Average '.money($trips['average'], 'never').' a trip', 'receipt-text'],
        ],
    ];
    $tables = [
        ['Experiences', 'sparkles', $report['experiences'], 'Experience'],
        ['How guests heard about us', 'megaphone', $report['heard'], 'Answer at checkout'],
    ];
@endphp

@section('content')
    <x-admin.page-header title="Reports" :description="'Money and trips for '.$period->label().' (Chicago time).'">
        <x-slot:actions>
            @foreach (['trips' => 'Trips', 'daily' => 'Money by day', 'boats' => 'Boats'] as $type => $label)
                <x-button :href="route('admin.reports.export', $query + ['type' => $type])" variant="outline" size="sm"><i data-lucide="download" class="h-4 w-4"></i>{{ $label }} CSV</x-button>
            @endforeach
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.guide class="mt-6" :steps="[
        'Pick a period above. Every number is worked out from the records themselves when you open the page — nothing is estimated.',
        'Money counts the day it moved: card payments on the day they were paid, refunds on the day they went back. Commission is what the ledger recorded on charters, as on the dashboard and Finance.',
        'Trips are counted by the day they were booked — or switch to the day they run. Cancelled trips are counted apart; trip value is each trip’s total less any refund.',
        'The CSV downloads are for your spreadsheet or accountant. They have no guest phone numbers or emails.',
    ]" />

    {{-- The period --}}
    <section class="mt-6 rounded-2xl bg-white p-4 shadow-xs ring-1 ring-navy-100 sm:p-5" aria-label="Period">
        <div class="flex flex-wrap items-center gap-2">
            @foreach (App\Support\Admin\ReportPeriod::PRESETS as $key => $label)
                @continue($key === 'custom')
                <a href="{{ route('admin.reports.index', ['period' => $key, 'by' => $period->by]) }}" class="{{ $period->preset === $key ? $pillOn : $pillOff }}" @if ($period->preset === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('admin.reports.index') }}" class="mt-4 flex flex-wrap items-end gap-3 border-t border-navy-100 pt-4">
            <input type="hidden" name="period" value="custom">
            <label class="text-xs font-bold text-navy-600">From<input type="date" name="from" value="{{ $period->from->toDateString() }}" min="{{ App\Support\Admin\ReportPeriod::EARLIEST }}" class="{{ $field }} mt-1 block" required></label>
            <label class="text-xs font-bold text-navy-600">To<input type="date" name="to" value="{{ $period->to->toDateString() }}" min="{{ App\Support\Admin\ReportPeriod::EARLIEST }}" class="{{ $field }} mt-1 block" required></label>
            <label class="text-xs font-bold text-navy-600">Count trips by
                <select name="by" class="{{ $field }} mt-1 block">
                    @foreach (App\Support\Admin\ReportPeriod::BY as $key => $label)
                        <option value="{{ $key }}" @selected($period->by === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <x-button type="submit" variant="dark" size="sm">Show</x-button>
        </form>
        @if ($period->problem)
            <p class="mt-3 flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-800 ring-1 ring-amber-200" role="status"><i data-lucide="circle-alert" class="h-4 w-4 shrink-0"></i>{{ $period->problem }}</p>
        @endif
    </section>

    {{-- Money, then trips: four numbers each --}}
    @foreach (['money' => ['Money', 'By the day the money moved.'], 'trips' => ['Trips', 'By '.($period->by === 'trip' ? 'the day they run' : 'the day they were booked').'.']] as $group => [$heading, $sub])
        <section class="mt-8" aria-labelledby="reports-{{ $group }}">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="reports-{{ $group }}" class="text-lg font-extrabold text-navy-950">{{ $heading }}</h2>
                <p class="text-xs text-navy-500">{{ $sub }}@if ($report['compare']) {{ $period->isRunning() ? 'So far, compared with the same days before:' : 'Compared with' }} {{ $report['compare']['label'] }}.@endif</p>
            </div>
            <dl class="mt-3 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($tiles[$group] as [$label, $value, $change, $note, $icon])
                    <div class="rounded-2xl bg-white p-5 shadow-xs ring-1 ring-navy-100">
                        <dt class="flex items-center justify-between gap-3 text-xs font-bold uppercase tracking-[0.15em] text-navy-400">{{ $label }}<i data-lucide="{{ $icon }}" class="h-5 w-5 text-navy-300"></i></dt>
                        <dd class="mt-2 flex flex-wrap items-baseline gap-2">
                            <span class="text-2xl font-extrabold text-navy-950">{{ $value }}</span>
                            @if ($change)
                                <span @class(['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-bold', 'bg-emerald-100 text-emerald-800' => str_starts_with($change, '+'), 'bg-red-100 text-red-700' => ! str_starts_with($change, '+')])><i data-lucide="{{ str_starts_with($change, '+') ? 'trending-up' : 'trending-down' }}" class="h-3 w-3"></i>{{ $change }}</span>
                            @endif
                        </dd>
                        <dd class="mt-1 text-xs text-navy-500">{{ $note }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($group === 'money')
                <p class="mt-3 text-xs text-navy-500">Card processing fees (Stripe) on these payments: <span class="font-bold text-navy-800">{{ money($money['fees'], 'always') }}</span>.</p>
            @else
                <p class="mt-3 text-xs text-navy-500">On the trips still on: taxes charged <span class="font-bold text-navy-800">{{ money($trips['tax'], 'always') }}</span> · gratuity <span class="font-bold text-navy-800">{{ money($trips['gratuity'], 'always') }}</span> · discounts given <span class="font-bold text-navy-800">{{ money($trips['discount'], 'always') }}</span>. Refunded on all these trips: {{ money($trips['refunded'], 'always') }}.</p>
            @endif
        </section>
    @endforeach

    {{-- Over time --}}
    <section class="mt-8 rounded-2xl bg-white shadow-xs ring-1 ring-navy-100">
        <div class="border-b border-navy-100 px-5 py-4">
            <h2 class="text-base font-extrabold text-navy-950">Over time</h2>
            <p class="text-xs text-navy-500">Each bar is one {{ $chart['unit'] }}'s card payments. Point at a bar to see it and the trips {{ $tripWord }}.</p>
        </div>
        <div class="p-5">
            @if ($chart['max'] === 0 && $trips['booked'] === 0)
                <x-admin.empty-state icon="chart-no-axes-column" title="Nothing in this period" text="No card payments or trips yet. Try a longer period, such as this year." />
            @else
                <svg viewBox="0 0 {{ $chartW }} {{ $chartH }}" preserveAspectRatio="none" class="h-44 w-full" role="img" aria-label="Card payments per {{ $chart['unit'] }}, {{ $period->label() }}: {{ money($money['received'], 'never') }} in total">
                    @foreach ([0.25, 0.5, 0.75] as $line)
                        <line x1="0" x2="{{ $chartW }}" y1="{{ round($chartH * $line, 1) }}" y2="{{ round($chartH * $line, 1) }}" class="stroke-navy-100" stroke-width="1" vector-effect="non-scaling-stroke" />
                    @endforeach
                    @foreach ($chart['buckets'] as $i => $bucket)
                        @php
                            $barH = $chart['max'] > 0 && $bucket['received'] > 0 ? max(3, ($bucket['received'] / $chart['max']) * ($chartH - 6)) : 2;
                        @endphp
                        <rect x="{{ round($i * ($barW + $gap), 2) }}" y="{{ round($chartH - $barH, 2) }}" width="{{ round(max($barW, 1), 2) }}" height="{{ round($barH, 2) }}" rx="2"
                              @class(['transition-opacity hover:opacity-80', 'fill-brass-400' => $bucket['received'] > 0, 'fill-navy-100' => $bucket['received'] === 0])>
                            <title>{{ $bucket['label'] }} · {{ money($bucket['received'], 'never') }} · {{ $bucket['trips'] }} {{ Str::plural('trip', $bucket['trips']) }} {{ $tripWord }}</title>
                        </rect>
                    @endforeach
                </svg>
                <div class="mt-2 flex justify-between gap-4 text-[11px] font-semibold text-navy-400">
                    <span>{{ $chart['buckets'][0]['label'] ?? '' }}</span>
                    <span class="text-right">{{ $chart['buckets'][$count - 1]['label'] ?? '' }}</span>
                </div>
            @endif
        </div>
    </section>

    {{-- By boat --}}
    <x-admin.card flush class="mt-8">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-navy-100 px-5 py-4">
            <div>
                <h2 class="text-base font-extrabold text-navy-950">By boat</h2>
                <p class="text-xs text-navy-500">Trips still on, by trip value.{{ $report['boats_total'] > count($report['boats']) ? ' The top '.count($report['boats']).' of '.$report['boats_total'].' — the Boats CSV has them all.' : '' }}</p>
            </div>
        </div>
        <x-admin.table min="min-w-[40rem]">
            <x-slot:head><th scope="col">Boat</th><th scope="col" class="text-right">Trips</th><th scope="col" class="text-right">Hours</th><th scope="col" class="text-right">Guests</th><th scope="col" class="text-right">Trip value</th><th scope="col" class="text-right">Our commission</th></x-slot:head>
            @forelse ($report['boats'] as $boat)
                <tr>
                    <td class="font-semibold text-navy-950">{{ $boat['name'] }}</td>
                    <td class="text-right tabular-nums">{{ $boat['trips'] }}</td>
                    <td class="text-right tabular-nums">{{ $boat['hours'] }}</td>
                    <td class="text-right tabular-nums">{{ $boat['guests'] }}</td>
                    <td class="text-right font-semibold tabular-nums text-navy-950">{{ money($boat['value'], 'never') }}</td>
                    <td class="text-right tabular-nums">{{ $boat['commission'] > 0 ? money($boat['commission'], 'never') : '—' }}</td>
                </tr>
            @empty
                <x-admin.empty-row :colspan="6" icon="sailboat" title="No trips in this period" text="Boats show here once they have a trip in the period." />
            @endforelse
        </x-admin.table>
    </x-admin.card>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @foreach ($tables as [$title, $icon, $rows, $column])
            <x-admin.card flush>
                <h2 class="border-b border-navy-100 px-5 py-4 text-base font-extrabold text-navy-950">{{ $title }}</h2>
                <x-admin.table min="min-w-[24rem]">
                    <x-slot:head><th scope="col">{{ $column }}</th><th scope="col" class="text-right">Trips</th><th scope="col" class="text-right">Trip value</th></x-slot:head>
                    @forelse ($rows as $row)
                        <tr><td class="font-semibold text-navy-900">{{ $row['name'] }}</td><td class="text-right tabular-nums">{{ $row['trips'] }}</td><td class="text-right tabular-nums">{{ money($row['value'], 'never') }}</td></tr>
                    @empty
                        <x-admin.empty-row :colspan="3" :icon="$icon" title="No trips in this period" />
                    @endforelse
                </x-admin.table>
            </x-admin.card>
        @endforeach

        <x-admin.card flush>
            <h2 class="border-b border-navy-100 px-5 py-4 text-base font-extrabold text-navy-950">Promo codes</h2>
            <x-admin.table min="min-w-[24rem]">
                <x-slot:head><th scope="col">Code</th><th scope="col" class="text-right">Trips</th><th scope="col" class="text-right">Discount given</th><th scope="col" class="text-right">Trip value</th></x-slot:head>
                @forelse ($report['promos'] as $row)
                    <tr><td class="font-mono font-semibold text-navy-900">{{ $row['name'] }}</td><td class="text-right tabular-nums">{{ $row['trips'] }}</td><td class="text-right tabular-nums">{{ money($row['discount'], 'never') }}</td><td class="text-right tabular-nums">{{ money($row['value'], 'never') }}</td></tr>
                @empty
                    <x-admin.empty-row :colspan="4" icon="tag" title="No promo codes used in this period" />
                @endforelse
            </x-admin.table>
        </x-admin.card>

        <x-admin.card title="Busiest days of the week">
            <p class="-mt-2 mb-4 text-xs text-navy-500">The day trips still on run (Chicago time).</p>
            <ul class="space-y-2.5">
                @foreach ($report['weekdays'] as $day)
                    <li class="grid grid-cols-[6.5rem_1fr_2.5rem] items-center gap-3 text-sm">
                        <span class="font-semibold text-navy-800">{{ $day['name'] }}</span>
                        {{-- An SVG bar: its width is an attribute, so no inline style (the CSP allows none). --}}
                        <svg viewBox="0 0 100 10" preserveAspectRatio="none" class="h-2.5 w-full" aria-hidden="true"><rect width="100" height="10" rx="5" class="fill-navy-50" /><rect width="{{ round($day['trips'] / $maxWeekday * 100, 1) }}" height="10" rx="5" class="fill-brass-400" /></svg>
                        <span class="text-right font-bold tabular-nums text-navy-950">{{ $day['trips'] }}</span>
                    </li>
                @endforeach
            </ul>
        </x-admin.card>
    </div>
@endsection
