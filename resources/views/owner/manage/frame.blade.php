{{--
    Manage a boat (6.5): the boat's header (status, view on the site, pause / unpause) and Boatsetter-style tabs.
    @include('owner.manage.frame', ['boat' => $boat, 'tab' => 'availability', 'pending' => [...]])
--}}
@use('App\Enums\BoatStatus')
@php
    $tabs = [
        'calendar' => ['Calendar', route('owner.calendar', ['boat' => $boat->ulid]), 'calendar-days'],
        'availability' => ['Availability', route('owner.boats.availability', $boat), 'clock'],
        'pricing' => ['Durations & pricing', route('owner.boats.pricing', $boat), 'tag'],
        'addons' => ['Add-ons', route('owner.boats.addons', $boat), 'gift'],
        'details' => ['Details & insurance', route('listing.edit', $boat), 'pencil'],
    ];
    $paused = $boat->status === BoatStatus::Paused;
@endphp

@if (session('status'))
    <p class="mt-8 rounded-2xl bg-emerald-50 p-4 text-sm font-semibold text-emerald-800 ring-1 ring-emerald-200" role="status">{{ session('status') }}</p>
@endif
@if ($errors->has('action'))
    <p class="mt-8 rounded-2xl bg-red-50 p-4 text-sm font-semibold text-red-700 ring-1 ring-red-200" role="alert">{{ $errors->first('action') }}</p>
@endif

<div class="mt-8 flex flex-col gap-5 rounded-3xl bg-white p-5 shadow-xs ring-1 ring-navy-100 sm:flex-row sm:items-center sm:p-6">
    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-2">
            <span @class(['rounded-full px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider', 'bg-emerald-100 text-emerald-800' => ! $paused && $boat->booking_enabled, 'bg-navy-100 text-navy-700' => $paused, 'bg-amber-100 text-amber-800' => ! $paused && ! $boat->booking_enabled])>{{ $paused ? 'Paused' : ($boat->booking_enabled ? 'Live · taking bookings' : 'Live · not taking bookings') }}</span>
            @if ($pending)
                <span class="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider text-amber-800">{{ $boat->changes_submitted_at ? 'Changes in review' : 'Changes not sent' }}</span>
            @endif
        </div>
        <p class="mt-2 truncate font-display text-2xl text-navy-950">{{ $boat->title }}</p>
        @if (! $boat->booking_enabled && $boat->unavailable_reason)
            <p class="mt-1 text-xs text-amber-800">{{ $boat->unavailable_reason }}</p>
        @endif
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @if (! $paused)
            <a href="{{ route('yachts.show', $boat->slug) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-full border border-navy-200 px-4 py-2.5 text-xs font-bold text-navy-900 transition hover:border-navy-950"><i data-lucide="external-link" class="h-4 w-4"></i>View on the site</a>
        @endif
        @if (in_array($boat->status, [BoatStatus::Published, BoatStatus::Paused], true))
            <form method="POST" action="{{ route('owner.boats.status', $boat) }}">
                @csrf
                <input type="hidden" name="action" value="{{ $paused ? 'unpause' : 'pause' }}">
                <button type="submit" class="inline-flex items-center gap-1.5 rounded-full bg-navy-950 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-navy-800"><i data-lucide="{{ $paused ? 'play' : 'pause' }}" class="h-4 w-4"></i>{{ $paused ? 'Unpause' : 'Pause' }}</button>
            </form>
        @endif
    </div>
</div>

@if ($pending)
    <p class="mt-4 flex items-start gap-2 rounded-2xl bg-amber-50 p-4 text-sm leading-relaxed text-amber-900 ring-1 ring-amber-200">
        <i data-lucide="clock" class="mt-0.5 h-4 w-4 shrink-0"></i>
        @if ($boat->changes_submitted_at)
            Your changes to the price, specs, location or insurance are with our team. Guests see the current details until they are approved.
        @else
            You changed the price, specs, location or insurance. <a href="{{ route('listing.edit', $boat) }}" class="font-bold underline">Submit your changes</a> on the review page so our team can approve them.
        @endif
    </p>
@endif

<nav class="no-scrollbar relative mt-6 overflow-x-auto" aria-label="Manage {{ $boat->title }}">
    <div class="flex w-max gap-1 rounded-full bg-white p-1 text-xs font-bold shadow-xs ring-1 ring-navy-100">
        @foreach ($tabs as $key => [$label, $url, $icon])
            <a href="{{ $url }}" @class(['inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-4 py-2.5', 'bg-navy-950 text-white' => $tab === $key, 'text-navy-500 hover:text-navy-950' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif><i data-lucide="{{ $icon }}" class="h-4 w-4"></i>{{ $label }}</a>
        @endforeach
    </div>
</nav>
