@extends('layouts.app', [
    'title' => 'Extend your trip',
    'page' => 'extension-pay',
    'robots' => 'noindex',
    'headerSolid' => true,
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

{{--
    Pay for a trip extension (PLAN §7.9, 8.5; Account\TripExtensionController@show). The checkout's card choice
    (saved card in one tap, or a new card in Stripe's Payment Element / the fake gateway's test card) and the hold
    timer; the lines are QuoteService::extension()'s, kept on the hold. resources/js/pages/extension-pay.js takes the
    payment; only the provider's word confirms it.
--}}
@php
    $tz = config('app.display_timezone');
    $cardField = 'w-full rounded-xl border border-navy-200 px-4 py-3.5 text-sm focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100';
    $preferred = $savedCards->first(fn ($saved) => $saved->is_default && ! $saved->isExpired()) ?? $savedCards->first(fn ($saved) => ! $saved->isExpired());
    $hours = $extension->hours.' '.Str::plural('hour', $extension->hours);
@endphp

@section('content')
    <x-account.shell active="trips" heading="Extend your trip" :back="['Your trip', route('account.trips.show', $trip)]">
        <form id="extension-form" class="mt-8 grid items-start gap-6 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]" novalidate data-extension="{{ json_encode($data) }}">
            <div class="space-y-6">
                <p class="flex items-center gap-2 rounded-2xl bg-brass-50 px-5 py-4 text-sm font-semibold text-navy-800 ring-1 ring-brass-200" role="status">
                    <i data-lucide="timer" class="h-4 w-4 shrink-0 text-brass-600"></i>We're holding the extra time for you for <span id="hold-timer" class="tabular-nums">10:00</span>
                </p>
                @if (session('status'))
                    <p class="rounded-2xl bg-navy-50 p-4 text-sm font-semibold text-navy-700 ring-1 ring-navy-100" role="status">{{ session('status') }}</p>
                @endif
                <p data-checkout-error hidden role="alert" class="flex items-center gap-3 rounded-2xl bg-red-50 px-5 py-4 text-sm font-semibold text-red-700 ring-1 ring-red-200"></p>

                <fieldset class="rounded-3xl bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-7">
                    <legend class="sr-only">Payment</legend>
                    <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                        <h2 class="text-lg font-extrabold text-navy-950">Payment</h2>
                        <p class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700"><i data-lucide="lock" class="h-3.5 w-3.5"></i>256-bit SSL encrypted</p>
                    </div>
                    @include('booking.partials.card-choice', ['provider' => $data['provider']])
                    <button type="submit" id="pay-btn" class="mt-8 inline-flex w-full items-center justify-center gap-3 rounded-full bg-brass-400 px-8 py-5 text-base font-extrabold text-navy-950 shadow-glow transition hover:-translate-y-0.5 hover:bg-brass-300 disabled:cursor-wait disabled:opacity-80">
                        <i data-lucide="lock" class="h-5 w-5"></i><span id="pay-label">Pay {{ money($extension->total_cents, 'always') }} &amp; extend</span>
                    </button>
                    <p class="mt-4 text-center text-xs text-navy-400">Extensions can't be refunded once paid. You'll get a receipt and the updated calendar file by email.</p>
                </fieldset>
            </div>

            <aside class="order-first space-y-6 lg:order-none">
                <section class="rounded-3xl bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-7" aria-labelledby="extension-title">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-brass-600">{{ $trip->reference }}</p>
                    <h2 id="extension-title" class="mt-1 text-lg font-extrabold text-navy-950">+{{ $hours }} on {{ $trip->boat?->title ?? 'your yacht' }}</h2>
                    <p class="mt-1 text-sm text-navy-500">Your trip will end at <strong class="text-navy-950">{{ $extension->new_ends_at->setTimezone($tz)->format('g:i A') }}</strong> instead of {{ $extension->old_ends_at->setTimezone($tz)->format('g:i A') }}.</p>
                    <dl class="mt-5 space-y-3 border-t border-navy-100 pt-5 text-sm">
                        @foreach ((array) $extension->lines as $line)
                            <div class="flex items-start justify-between gap-4">
                                <dt class="min-w-0 text-navy-600">{{ $line['label'] }}<span class="block text-xs text-navy-400">{{ $line['description'] }}</span></dt>
                                <dd class="shrink-0 font-semibold text-navy-950">{{ money((int) $line['amount_cents'], 'always') }}</dd>
                            </div>
                        @endforeach
                        <div class="flex items-center justify-between gap-4 border-t border-navy-100 pt-4">
                            <dt class="font-extrabold text-navy-950">Total today</dt>
                            <dd class="text-xl font-extrabold text-navy-950">{{ money($extension->total_cents, 'always') }}</dd>
                        </div>
                    </dl>
                </section>
            </aside>
        </form>
    </x-account.shell>
@endsection

@if ($data['provider'] === 'stripe')
    @push('head')
        {{-- Stripe.js must load from Stripe itself (PCI); allowed by the CSP with the Stripe driver. --}}
        <script src="https://js.stripe.com/v3/" nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    @endpush
@endif
