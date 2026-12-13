{{--
    Captain area frame (8.1): the owner dashboard's design (mockup owner-dashboard.html) — pill nav, eyebrow + heading,
    page actions — plus the bell (unread count) and the flash messages.

    <x-captain.shell active="trips" heading="My trips" :unread="$unread">
        <x-slot:actions> … </x-slot:actions>
        …page content…
    </x-captain.shell>

    `nav` false hides the section pills (an application still waiting for the team).
--}}
@props(['active', 'heading', 'intro' => null, 'unread' => 0, 'nav' => true])

@php
    $items = [
        'dashboard' => ['Dashboard', route('captain.dashboard')],
        'offers' => ['Trip offers', route('captain.offers.index')],
        'trips' => ['My trips', route('captain.trips.index')],
        'earnings' => ['Earnings', route('captain.earnings')],
        'availability' => ['Availability', route('captain.availability')],
        'profile' => ['Profile', route('captain.profile')],
    ];
@endphp

<div class="container max-w-5xl">
    @if ($nav)
        <div class="relative mt-6 overflow-x-auto no-scrollbar" data-owner-nav>
            <nav class="flex w-max min-w-full gap-1 rounded-full bg-white p-1 text-sm font-bold shadow-xs ring-1 ring-navy-100 sm:min-w-0" aria-label="Captain">
                @foreach ($items as $key => [$label, $url])
                    <a href="{{ $url }}" @class([
                        'flex-1 whitespace-nowrap rounded-full px-5 py-2.5 text-center',
                        'bg-navy-950 text-white' => $active === $key,
                        'text-navy-500 hover:text-navy-950' => $active !== $key,
                    ]) @if ($active === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </div>
    @endif

    <div class="mt-10 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="flex items-center gap-3 text-xs font-bold uppercase tracking-[0.3em] text-brass-600"><span class="h-px w-10 bg-brass-400"></span>Captain</p>
            <h1 class="mt-3 font-display text-4xl text-navy-950 md:text-5xl">{{ $heading }}</h1>
            @if ($intro)
                <p class="mt-3 max-w-2xl text-sm leading-relaxed text-navy-500">{{ $intro }}</p>
            @endif
        </div>
        <div class="flex items-center gap-3">
            {{ $actions ?? '' }}
            <a href="{{ route('captain.notifications') }}" @class([
                'relative grid h-11 w-11 shrink-0 place-items-center rounded-full ring-1 transition',
                'bg-navy-950 text-white ring-navy-950' => $active === 'notifications',
                'bg-white text-navy-700 ring-navy-100 hover:text-navy-950' => $active !== 'notifications',
            ]) aria-label="Notifications{{ $unread ? ' ('.$unread.' unread)' : '' }}">
                <i data-lucide="bell" class="h-5 w-5"></i>
                @if ($unread)
                    <span class="absolute -right-1 -top-1 grid h-5 min-w-5 place-items-center rounded-full bg-red-600 px-1 text-[10px] font-extrabold text-white">{{ $unread > 99 ? '99+' : $unread }}</span>
                @endif
            </a>
        </div>
    </div>

    @if (session('status'))
        <p class="mt-8 rounded-2xl bg-emerald-50 p-4 text-sm font-semibold text-emerald-800 ring-1 ring-emerald-200" role="status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="mt-8 flex items-start gap-2 rounded-2xl bg-red-50 p-4 text-sm font-semibold text-red-700 ring-1 ring-red-200" role="alert"><i data-lucide="circle-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>{{ session('error') }}</p>
    @endif

    {{ $slot }}
</div>
