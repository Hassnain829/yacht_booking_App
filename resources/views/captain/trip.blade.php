@extends('layouts.app', [
    'title' => 'Trip '.$trip->reference,
    'page' => 'captain',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

@php
    $isOffer = $trip->kind === 'offer';
    $release = $errors->getBag('release');
@endphp

@section('content')
    <x-captain.shell :active="$isOffer ? 'offers' : 'trips'" :heading="$trip->experience" :unread="$unread">
        <x-slot:actions>
            <a href="{{ $isOffer ? route('captain.offers.index') : route('captain.trips.index') }}" class="inline-flex items-center gap-1.5 text-sm font-bold text-navy-500 hover:text-navy-950"><i data-lucide="arrow-left" class="h-4 w-4"></i>{{ $isOffer ? 'All offers' : 'All trips' }}</a>
        </x-slot:actions>

        <div class="mt-10 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
            <div class="space-y-6">
                <section class="rounded-[2rem] bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-8">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($isOffer)
                            <span class="rounded-full bg-brass-100 px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider text-brass-800">Trip offer</span>
                        @else
                            <span @class(['rounded-full px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider', 'bg-amber-100 text-amber-800' => $trip->upcoming && ! $trip->acknowledged, 'bg-emerald-100 text-emerald-800' => $trip->upcoming && $trip->acknowledged, 'bg-navy-50 text-navy-500' => ! $trip->upcoming])>{{ $trip->status_label }}</span>
                        @endif
                        <span class="text-xs font-semibold text-navy-400">Booking {{ $trip->reference }}</span>
                    </div>
                    <dl class="mt-6 grid gap-5 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">When</dt><dd class="mt-1 font-semibold text-navy-950">{{ $trip->starts_at->format('l, F j, Y') }}<br>{{ $trip->starts_at->format('g:i A') }} – {{ $trip->ends_at->format('g:i A') }} <span class="font-normal text-navy-500">({{ $trip->hours }} {{ Str::plural('hour', $trip->hours) }}, Chicago time)</span></dd></div>
                        <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Boat</dt><dd class="mt-1 font-semibold text-navy-950">{{ $trip->boat }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Guests</dt><dd class="mt-1 font-semibold text-navy-950">{{ $trip->guests }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Booked by</dt><dd class="mt-1 font-semibold text-navy-950">{{ $trip->guest_name }}</dd></div>
                        @if ($trip->occasion)
                            <div class="sm:col-span-2"><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Occasion</dt><dd class="mt-1 font-semibold text-navy-950">{{ $trip->occasion }}</dd></div>
                        @endif
                    </dl>
                </section>

                <section class="rounded-[2rem] bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-8">
                    <h2 class="font-bold text-navy-950">Where</h2>
                    <div class="mt-3 flex items-start justify-between gap-4">
                        <p class="text-sm text-navy-600"><span class="font-semibold text-navy-950">{{ $trip->harbor ?? 'Harbor to be confirmed' }}</span>@if ($trip->address)<br>{{ $trip->address }}@endif</p>
                        @if ($trip->map_url)
                            <a href="{{ $trip->map_url }}" target="_blank" rel="noopener" class="inline-flex shrink-0 items-center gap-1 text-sm font-bold text-brass-600 hover:text-brass-700">Map <i data-lucide="arrow-up-right" class="h-4 w-4"></i></a>
                        @endif
                    </div>
                    <h2 class="mt-6 font-bold text-navy-950">Notes from our team</h2>
                    <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-navy-600">{{ $trip->notes ?: 'No notes for this trip.' }}</p>
                    <p class="mt-6 flex items-start gap-2 rounded-xl bg-navy-50 p-3 text-xs leading-relaxed text-navy-600"><i data-lucide="shield-check" class="h-4 w-4 shrink-0 text-brass-500"></i>Recognize the group at the dock by the booking reference and the name above. Need to reach the guest? Call our team — guests' phone numbers and emails stay private.</p>
                </section>
            </div>

            <aside class="space-y-6">
                <section class="rounded-[2rem] bg-navy-950 p-6 text-white md:p-8">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-brass-300">Your pay</p>
                    <p class="mt-2 font-display text-4xl">{{ money($trip->pay_cents, 'never') }}</p>
                    <p class="mt-1 text-xs text-white/60">{{ $trip->hours }} {{ Str::plural('hour', $trip->hours) }} at your rate. Gratuity on top when the guest adds it.</p>

                    @if ($isOffer)
                        <p class="mt-6 text-sm text-white/80">Answer by <span class="font-bold text-white">{{ $trip->expires_at->format('D, M j · g:i A') }}</span>. The first captain to accept gets the trip.</p>
                        <form method="POST" action="{{ route('captain.offers.accept', $trip->offer) }}" class="mt-5">
                            @csrf
                            <x-button type="submit" size="block">Accept trip</x-button>
                        </form>
                        <form method="POST" action="{{ route('captain.offers.decline', $trip->offer) }}" class="mt-3 space-y-3">
                            @csrf
                            <label for="decline-reason" class="sr-only">Why are you declining? (optional)</label>
                            <input id="decline-reason" name="reason" maxlength="300" placeholder="Why not? (optional)" class="w-full rounded-xl border border-white/15 bg-white/5 px-4 py-3 text-sm text-white placeholder:text-white/40 focus:border-brass-300 focus:outline-hidden">
                            <x-button type="submit" variant="light" size="block">Decline</x-button>
                        </form>
                    @elseif ($trip->upcoming && ! $trip->acknowledged)
                        <p class="mt-6 text-sm text-white/80">Our team gave you this trip. Let them know you have it.</p>
                        <form method="POST" action="{{ route('captain.trips.acknowledge', $trip->ulid) }}" class="mt-5">
                            @csrf
                            <x-button type="submit" size="block" icon-left="check">Acknowledge trip</x-button>
                        </form>
                    @elseif ($trip->upcoming)
                        <p class="mt-6 flex items-center gap-2 text-sm font-semibold text-emerald-300"><i data-lucide="circle-check" class="h-4 w-4"></i>You have this trip.</p>
                    @endif
                </section>

                @if (! $isOffer && $trip->upcoming)
                    <section class="rounded-[2rem] bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-8" id="release">
                        <h2 class="font-bold text-navy-950">Can't make it?</h2>
                        @if ($trip->can_release)
                            <p class="mt-2 text-sm text-navy-500">You can give this trip back until {{ $trip->release_by->format('D, M j · g:i A') }}. Our team then finds another captain.</p>
                            <form method="POST" action="{{ route('captain.trips.release', $trip->ulid) }}" class="mt-4 space-y-4">
                                @csrf
                                <x-form.textarea name="reason" id="release-reason" label="Why are you giving it back?" rows="3" required minlength="10" maxlength="500" :error="$release->first('reason')" />
                                <x-button type="submit" variant="outline" size="block">Give the trip back</x-button>
                            </form>
                        @else
                            <p class="mt-2 text-sm text-navy-500">It's too close to the trip to give it back online. Please call us at <a href="tel:{{ config('site.business.phone_href') }}" class="font-bold text-navy-950 underline">{{ config('site.business.phone') }}</a>.</p>
                        @endif
                    </section>
                @endif
            </aside>
        </div>
    </x-captain.shell>
@endsection
