{{--
    One trip or offer in the captain area (CaptainTrips → Fluent). An offer shows the pay, the deadline and
    Accept / Decline; a trip links to its page. Never the guest's phone or email (R6).
--}}
@php
    $isOffer = $trip->kind === 'offer';
    $muted = ! $isOffer && ! $trip->upcoming;
@endphp

<article class="flex flex-col gap-5 rounded-[1.75rem] bg-white p-4 shadow-card ring-1 ring-navy-100 sm:flex-row sm:items-center sm:p-5" id="{{ $isOffer ? 'offer-'.$trip->offer : 'trip-'.$trip->reference }}">
    <div class="flex items-center gap-4">
        <div class="grid h-20 w-20 shrink-0 place-items-center rounded-2xl {{ $muted ? 'bg-navy-50 text-navy-500' : 'bg-navy-950 text-white' }} text-center leading-none">
            <span>
                <span class="block text-[10px] font-bold uppercase tracking-[0.2em] {{ $muted ? '' : 'text-brass-300' }}">{{ $trip->starts_at->format('M') }}</span>
                <span class="mt-1 block font-display text-3xl">{{ $trip->starts_at->format('j') }}</span>
                <span class="mt-1 block text-[10px] font-semibold opacity-70">{{ $trip->starts_at->format('D') }}</span>
            </span>
        </div>
        <div class="min-w-0 sm:hidden">
            @if ($isOffer)
                <span class="rounded-full bg-brass-100 px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider text-brass-800">Trip offer</span>
            @else
                <span @class(['rounded-full px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider', 'bg-amber-100 text-amber-800' => $trip->upcoming && ! $trip->acknowledged, 'bg-emerald-100 text-emerald-800' => $trip->upcoming && $trip->acknowledged, 'bg-navy-50 text-navy-500' => ! $trip->upcoming])>{{ $trip->status_label }}</span>
            @endif
            <p class="mt-2 font-display text-xl text-navy-950">{{ $trip->experience }}</p>
        </div>
    </div>

    <div class="min-w-0 flex-1">
        <div class="hidden flex-wrap items-center gap-2 sm:flex">
            @if ($isOffer)
                <span class="rounded-full bg-brass-100 px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider text-brass-800">Trip offer</span>
            @else
                <span @class(['rounded-full px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider', 'bg-amber-100 text-amber-800' => $trip->upcoming && ! $trip->acknowledged, 'bg-emerald-100 text-emerald-800' => $trip->upcoming && $trip->acknowledged, 'bg-navy-50 text-navy-500' => ! $trip->upcoming])>{{ $trip->status_label }}</span>
            @endif
            <span class="text-xs text-navy-400">{{ $trip->reference }}</span>
        </div>
        <h2 class="mt-2 hidden truncate font-display text-2xl text-navy-950 sm:block">{{ $trip->experience }}</h2>
        <p class="mt-1 text-sm text-navy-600">{{ $trip->boat }} · {{ $trip->starts_at->format('g:i A') }} – {{ $trip->ends_at->format('g:i A') }} · {{ $trip->guests }} {{ Str::plural('guest', $trip->guests) }}</p>
        <p class="mt-1 flex items-center gap-1.5 text-xs text-navy-400"><span class="sm:hidden">{{ $trip->reference }} · </span><i data-lucide="map-pin" class="h-3.5 w-3.5 shrink-0"></i>{{ $trip->harbor ?? 'Harbor to be confirmed' }}</p>
        @if ($isOffer)
            <p class="mt-3 inline-flex items-center gap-1.5 text-xs font-semibold text-amber-700"><i data-lucide="hourglass" class="h-4 w-4 text-amber-600"></i>Answer by {{ $trip->expires_at->format('D, M j · g:i A') }}</p>
        @endif
    </div>

    <div class="flex flex-col gap-3 border-t border-navy-100 pt-4 sm:items-end sm:border-0 sm:pt-0 sm:text-right">
        <div class="flex items-center justify-between gap-4 sm:block">
            <p class="text-xs text-navy-500">Your pay</p>
            <p class="text-xl font-extrabold text-navy-950 sm:mt-1">{{ money($trip->pay_cents, 'never') }}</p>
        </div>
        @if ($isOffer)
            <div class="flex gap-2">
                <form method="POST" action="{{ route('captain.offers.decline', $trip->offer) }}">
                    @csrf
                    <x-button type="submit" variant="outline" size="sm">Decline</x-button>
                </form>
                <form method="POST" action="{{ route('captain.offers.accept', $trip->offer) }}">
                    @csrf
                    <x-button type="submit" variant="dark" size="sm">Accept trip</x-button>
                </form>
            </div>
            <a href="{{ route('captain.trips.show', $trip->ulid) }}" class="text-xs font-bold text-brass-600 hover:text-brass-700">Trip details</a>
        @else
            <a href="{{ route('captain.trips.show', $trip->ulid) }}" class="inline-flex items-center gap-1 text-sm font-bold text-brass-600 hover:text-brass-700">{{ $trip->upcoming && ! $trip->acknowledged ? 'Open & acknowledge' : 'View trip' }}<i data-lucide="arrow-right" class="h-4 w-4"></i></a>
        @endif
    </div>
</article>
