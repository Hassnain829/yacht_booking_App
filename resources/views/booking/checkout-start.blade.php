@extends('layouts.app', [
    'title' => 'Secure checkout',
    'robots' => 'noindex', // one guest's trip (3.6)
    'headerSolid' => true,
    'mainClass' => 'pb-24 pt-28',
])

{{--
    Checkout start (PLAN 4.5): the trip from the boat page's card, before it is held. A guest logs in or creates an
    account right here (Fortify's own endpoints; afterwards they come back to this page); a signed-in guest
    continues, which holds the time (POST /checkout) and opens the checkout page. The price is QuoteService's.
--}}
@php
    $tz = config('app.display_timezone');
    $boat = $trip['boat'];
    $start = $trip['startsAt']->setTimezone($tz);
    $end = $start->addHours($trip['hours']);
    $cover = $yacht?->cover ?? App\Services\PublicCatalog::PLACEHOLDER;
    $harbor = $yacht?->harbor;
    $exact = fn (int $cents) => money($cents);
    $business = config('site.business');
@endphp

@section('content')
    <section class="border-b border-navy-100 bg-white">
        <div class="container flex flex-col gap-4 py-6 md:flex-row md:items-center md:justify-between">
            <ol class="flex items-center gap-2 text-xs font-bold sm:gap-3 sm:text-sm" aria-label="Progress">
                <li><a href="{{ $editUrl }}" class="flex items-center gap-2 text-navy-500 hover:text-navy-950"><span class="grid h-7 w-7 place-items-center rounded-full bg-navy-950 text-white"><i data-lucide="check" class="h-4 w-4"></i></span>Booking</a></li>
                <li class="h-px w-6 bg-navy-200 sm:w-10" aria-hidden="true"></li>
                <li class="flex items-center gap-2 text-navy-950" aria-current="step"><span class="grid h-7 w-7 place-items-center rounded-full bg-brass-400 text-navy-950">2</span>Checkout</li>
                <li class="h-px w-6 bg-navy-200 sm:w-10" aria-hidden="true"></li>
                <li class="flex items-center gap-2 text-navy-400"><span class="grid h-7 w-7 place-items-center rounded-full bg-navy-100">3</span>Confirmed</li>
            </ol>
            <p class="inline-flex items-center gap-2 self-start text-xs font-semibold text-emerald-700 md:self-auto"><i data-lucide="lock" class="h-3.5 w-3.5"></i>Secure, encrypted checkout</p>
        </div>
    </section>

    <section class="pt-8">
        <div class="container grid gap-8 lg:grid-cols-[minmax(0,1fr)_420px]">
            <div class="min-w-0 space-y-6">
                <div>
                    <h1 class="font-display text-4xl text-navy-950 md:text-5xl">Secure checkout</h1>
                    <p class="mt-2 text-navy-500">{{ auth()->check() ? 'Check your trip, then continue to pay.' : 'Log in or create a free account to book — it keeps your trips and receipts in one place.' }}</p>
                    <ul class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-xs font-semibold text-navy-600">
                        <li class="inline-flex items-center gap-1.5"><i data-lucide="ship-wheel" class="h-4 w-4 text-brass-500"></i>Captain included</li>
                        <li class="inline-flex items-center gap-1.5"><i data-lucide="cloud-sun" class="h-4 w-4 text-brass-500"></i>Weather guarantee</li>
                        <li class="inline-flex items-center gap-1.5"><i data-lucide="badge-check" class="h-4 w-4 text-brass-500"></i>Instant confirmation</li>
                    </ul>
                </div>

                @auth
                    <div class="rounded-[2rem] bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-8">
                        <div class="flex items-center gap-4">
                            <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-brass-100 font-extrabold text-brass-800">{{ auth()->user()->initials }}</span>
                            <div class="min-w-0"><p class="font-bold text-navy-950">Booking as {{ auth()->user()->name }}</p><p class="truncate text-sm text-navy-500">{{ auth()->user()->email }}</p></div>
                        </div>
                        <form method="POST" action="{{ route('checkout.hold') }}" class="mt-6">
                            @csrf
                            <input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
                            @foreach ($holdFields as $name => $value)
                                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                            @endforeach
                            <x-button type="submit" icon="arrow-right" size="block">Continue to payment</x-button>
                        </form>
                        <p class="mt-4 flex items-center justify-center gap-2 text-xs text-navy-500"><i data-lucide="timer" class="h-4 w-4 text-brass-500"></i>We'll hold this time for you while you pay.</p>
                    </div>
                @else
                    <x-auth-inline phone-hint="Our team texts you if something about your trip changes." />
                @endauth
            </div>

            {{-- Trip summary --}}
            <aside class="order-first lg:order-none">
                <div class="lg:sticky lg:top-28 lg:-mx-4 lg:-mt-4 lg:max-h-[calc(100dvh-8rem)] lg:overflow-y-auto lg:px-4 lg:pt-4 lg:pb-4 no-scrollbar" data-sticky-panel>
                    <div class="overflow-hidden rounded-[2rem] bg-white shadow-card ring-1 ring-navy-100">
                        <div class="relative h-40 overflow-hidden">
                            <img src="{{ asset($cover) }}" alt="{{ $boat->title }}" class="h-full w-full object-cover">
                            <div class="absolute inset-0 bg-gradient-to-t from-navy-950 via-navy-950/30 to-transparent"></div>
                            <div class="absolute bottom-4 left-5 right-5 flex items-end justify-between text-white">
                                <div><p class="text-[10px] font-bold uppercase tracking-[0.2em] text-brass-300">{{ $trip['experience']?->name ?? 'Private charter' }}</p><p class="font-display text-2xl">{{ $boat->title }}</p></div>
                                <a href="{{ $editUrl }}" class="rounded-full bg-white/15 px-3 py-1.5 text-xs font-bold backdrop-blur hover:bg-white hover:text-navy-950">Edit<span class="sr-only"> booking</span></a>
                            </div>
                        </div>
                        <dl class="grid grid-cols-2 gap-px bg-navy-100 text-sm">
                            <div class="bg-white p-4"><dt class="text-[10px] font-bold uppercase tracking-[0.18em] text-navy-400">Date</dt><dd class="mt-1 font-bold text-navy-950">{{ $start->format('D, M j, Y') }}</dd></div>
                            <div class="bg-white p-4"><dt class="text-[10px] font-bold uppercase tracking-[0.18em] text-navy-400">Time</dt><dd class="mt-1 font-bold text-navy-950">{{ $start->format('g:i A') }} – {{ $end->format('g:i A') }}</dd></div>
                            <div class="bg-white p-4"><dt class="text-[10px] font-bold uppercase tracking-[0.18em] text-navy-400">Guests</dt><dd class="mt-1 font-bold text-navy-950">{{ $trip['guests'] }} {{ Str::plural('guest', $trip['guests']) }}</dd></div>
                            <div class="bg-white p-4"><dt class="text-[10px] font-bold uppercase tracking-[0.18em] text-navy-400">Departs</dt><dd class="mt-1 font-bold text-navy-950">{{ $harbor?->name ?? 'Chicago' }}</dd></div>
                        </dl>
                        <div class="border-t border-navy-100 p-5">
                            <dl class="space-y-2.5 text-sm">
                                @foreach ([...$quote->lines, ...$quote->adjustments] as $line)
                                    <div class="flex justify-between gap-4"><dt class="text-navy-600">{{ $line->label }}<span class="block text-[11px] text-navy-400">{{ $line->description }}</span></dt><dd class="font-semibold text-navy-900">{{ $exact($line->amountCents) }}</dd></div>
                                @endforeach
                            </dl>
                            <div class="mt-4 flex items-end justify-between border-t border-navy-200 pt-4">
                                <p class="font-bold text-navy-950">Total</p>
                                <p class="text-2xl font-extrabold text-navy-950">{{ $exact($quote->totalCents) }}</p>
                            </div>
                            <p class="mt-2 text-xs text-navy-500">Paid in full at checkout. Add-ons, gratuity and promo codes are on the next step.</p>
                        </div>
                        <a href="tel:{{ $business['phone_href'] }}" class="flex items-center justify-center gap-2 border-t border-navy-100 bg-shell px-5 py-3.5 text-xs font-semibold text-navy-600 transition hover:text-navy-950"><i data-lucide="phone" class="h-3.5 w-3.5 text-brass-500"></i>Questions before you book? Call {{ $business['phone'] }}</a>
                    </div>
                </div>
            </aside>
        </div>
    </section>
@endsection
