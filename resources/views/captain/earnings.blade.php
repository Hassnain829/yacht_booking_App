@extends('layouts.app', [
    'title' => 'Earnings',
    'page' => 'captain',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

{{--
    A captain's earnings (PLAN 8.4, D31; Captain\EarningsController): the owner earnings page's design. Pay per trip
    (fixed when they got it) + the guest's gratuity, pending for the complaint window after the trip, then owed; our
    team pays by bank transfer and records it. Only the captain's own ledger.
--}}
@php
    $cards = [
        ['wallet', 'Owed to you', $balances['available'], $balances['available'] < 0 ? 'Below zero: your next trips pay it back.' : 'Our team sends it by bank transfer.', true],
        ['hourglass', 'Pending', $balances['pending'] + $balances['on_hold'], $balances['next_release'] ? 'Next release '.$balances['next_release']->setTimezone(config('app.display_timezone'))->format('M j, g:i A') : 'Released '.$delayHours.' hours after each trip.', false],
        ['badge-dollar-sign', 'Paid to you', $balances['paid'], 'Total our team has sent so far.', false],
    ];
@endphp

@section('content')
    <x-captain.shell active="earnings" heading="Earnings" :unread="$unread" intro="Your pay for each trip, the guests' gratuity, and the payments our team sent you.">
        <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($cards as [$icon, $label, $amount, $note, $highlight])
                <div @class(['rounded-3xl p-5 ring-1', 'bg-navy-950 text-white ring-navy-950 shadow-card' => $highlight, 'bg-white ring-navy-100 shadow-xs' => ! $highlight])>
                    <div class="flex items-center justify-between gap-3">
                        <p @class(['text-xs font-bold uppercase tracking-[0.18em]', 'text-brass-300' => $highlight, 'text-navy-400' => ! $highlight])>{{ $label }}</p>
                        <i data-lucide="{{ $icon }}" @class(['h-5 w-5', 'text-brass-300' => $highlight, 'text-navy-300' => ! $highlight])></i>
                    </div>
                    <p @class(['mt-3 text-3xl font-extrabold', 'text-navy-950' => ! $highlight])>{{ $amount < 0 ? '−'.money(-$amount, 'always') : money($amount, 'always') }}</p>
                    <p @class(['mt-1 text-xs', 'text-white/60' => $highlight, 'text-navy-500' => ! $highlight])>{{ $note }}</p>
                </div>
            @endforeach
        </div>

        <section class="mt-8 rounded-3xl bg-white p-6 shadow-xs ring-1 ring-navy-100 md:p-7" aria-labelledby="how-pay">
            <h2 id="how-pay" class="text-lg font-extrabold text-navy-950">How your pay works</h2>
            <ol class="mt-5 grid gap-4 md:grid-cols-3">
                @foreach ([
                    ['ship-wheel', 'Trip ends', 'Your pay for the trip (the amount shown on the offer) and any gratuity from the guests are added as pending.'],
                    ['hourglass', $delayHours.'-hour window', 'Guests can report a problem for '.$delayHours.' hours after the trip. After that, the amount is owed to you.'],
                    ['landmark', 'Bank transfer', 'Our team sends what is owed to your bank and records it here. You get an email each time.'],
                ] as $i => [$icon, $stepTitle, $text])
                    <li class="flex gap-3">
                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full {{ $i === 0 ? 'bg-brass-400 text-navy-950' : 'bg-navy-50 text-brass-700' }}"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></span>
                        <span><span class="block text-sm font-bold text-navy-950">{{ $stepTitle }}</span><span class="mt-0.5 block text-xs leading-relaxed text-navy-500">{{ $text }}</span></span>
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="mt-8 rounded-3xl bg-white shadow-xs ring-1 ring-navy-100" aria-labelledby="statement">
            <div class="border-b border-navy-100 px-6 py-5 md:px-7">
                <h2 id="statement" class="text-lg font-extrabold text-navy-950">Statement</h2>
            </div>
            <ul class="divide-y divide-navy-100">
                @forelse ($statement as $row)
                    <li class="grid gap-x-4 gap-y-1 px-6 py-4 sm:grid-cols-[6.5rem_minmax(0,1fr)_auto] sm:items-center md:px-7">
                        <p class="text-xs font-semibold text-navy-500">{{ $row->date->format('M j, Y') }}</p>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-navy-950">{{ $row->title }}@if ($row->ref) <span class="font-semibold text-navy-400">· {{ $row->ref }}</span>@endif</p>
                            <p class="mt-0.5 truncate text-xs text-navy-500">{{ $row->detail }}</p>
                        </div>
                        <div class="flex items-center justify-between gap-3 sm:block sm:text-right">
                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $row->status_class }}">{{ $row->status_label }}</span>
                            <p @class(['text-sm font-extrabold sm:mt-1', 'text-red-600' => $row->amount_cents < 0, 'text-navy-950' => $row->amount_cents >= 0])>{{ $row->amount_cents < 0 ? '−'.money(-$row->amount_cents, 'always') : money($row->amount_cents, 'always') }}</p>
                            @if ($row->available_at)
                                <p class="hidden text-[11px] text-navy-400 sm:block">Owed from {{ $row->available_at->format('M j') }}</p>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="px-6 py-10 text-center text-sm text-navy-500">Your first trip's pay will show up here once the trip has run.</li>
                @endforelse
            </ul>
        </section>

        <section class="mt-8 rounded-3xl bg-white shadow-xs ring-1 ring-navy-100" aria-labelledby="payments">
            <div class="border-b border-navy-100 px-6 py-5 md:px-7">
                <h2 id="payments" class="text-lg font-extrabold text-navy-950">Payments from our team</h2>
            </div>
            <ul class="divide-y divide-navy-100">
                @forelse ($payments as $payment)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 md:px-7">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-navy-950">{{ $payment->reference }} <span class="font-semibold text-navy-400">· bank transfer</span></p>
                            <p class="mt-0.5 break-words text-xs text-navy-500">{{ $payment->paid_at?->setTimezone(config('app.display_timezone'))->format('M j, Y') }}@if ($payment->manual_reference) · ref {{ $payment->manual_reference }}@endif</p>
                        </div>
                        <p class="text-sm font-extrabold text-navy-950">{{ money($payment->amount_cents, 'always') }}</p>
                    </li>
                @empty
                    <li class="px-6 py-10 text-center text-sm text-navy-500">No payments yet.</li>
                @endforelse
            </ul>
        </section>
    </x-captain.shell>
@endsection
