@extends('layouts.app', [
    'title' => 'Captain dashboard',
    'page' => 'captain',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

@php
    // "Action required" cards (the owner dashboard's pattern), most urgent first.
    $notices = [];
    foreach ($upcoming->where('acknowledged', false) as $trip) {
        $notices[] = ['Action required', 'Please acknowledge your trip', $trip->starts_at->format('D, M j · g:i A').' on '.$trip->boat.' ('.$trip->reference.'). Our team gave you this trip — let them know you have it.', 'Open the trip', route('captain.trips.show', $trip->ulid)];
    }
    if ($captain->licenseExpired()) {
        $notices[] = ['License', 'Your license expired', 'You can\'t be given trips until our team approves your renewed license.', 'Update license', route('captain.profile').'#license'];
    } elseif ($captain->licenseExpiresSoon()) {
        $notices[] = ['License', 'Your license expires on '.$captain->license_expires_on->format('M j, Y'), 'Send us the renewed license so you keep getting trips.', 'Update license', route('captain.profile').'#license'];
    }
    if ($summary['offers'] > 0) {
        $notices[] = ['New', $summary['offers'].' '.Str::plural('trip offer', $summary['offers']).' waiting', 'The first captain to accept gets the trip.', 'See offers', route('captain.offers.index')];
    }
@endphp

@section('content')
    <x-captain.shell active="dashboard" heading="Captain dashboard" :unread="$unread">
        <div class="mt-10">
            <div class="flex flex-col gap-8 border-b border-navy-100 pb-10 md:flex-row md:items-center">
                <div class="flex items-center gap-5">
                    @if ($captain->photoUrl())
                        <img src="{{ $captain->photoUrl() }}" alt="" class="h-20 w-20 shrink-0 rounded-full object-cover">
                    @else
                        <span class="grid h-20 w-20 shrink-0 place-items-center rounded-full bg-navy-950 font-display text-3xl text-brass-300">{{ $captain->initials() }}</span>
                    @endif
                    <div>
                        <p class="font-display text-2xl text-navy-950">{{ $captain->name }}</p>
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-navy-400">{{ $captain->license_type->label() }} · up to {{ $captain->max_passengers_licensed }} guests</p>
                    </div>
                </div>
                <dl class="grid flex-1 grid-cols-3 divide-x divide-navy-100 rounded-3xl bg-white py-5 text-center shadow-xs ring-1 ring-navy-100 md:ml-auto md:max-w-lg">
                    <div class="flex flex-col-reverse px-3"><dt class="mt-1 text-xs text-navy-500">Trip offers</dt><dd class="text-xl font-extrabold text-navy-950">{{ $summary['offers'] }}</dd></div>
                    <div class="flex flex-col-reverse px-3"><dt class="mt-1 text-xs text-navy-500">Upcoming trips</dt><dd class="text-xl font-extrabold text-navy-950">{{ $summary['upcoming'] }}</dd></div>
                    <div class="flex flex-col-reverse px-3"><dt class="mt-1 text-xs text-navy-500">To acknowledge</dt><dd class="text-xl font-extrabold text-navy-950">{{ $summary['unacknowledged'] }}</dd></div>
                </dl>
            </div>

            @if ($notices)
                <div class="mt-10 space-y-5">
                    @foreach ($notices as [$tag, $noticeTitle, $text, $cta, $href])
                        <div class="flex flex-col gap-5 rounded-3xl bg-white p-6 shadow-card ring-1 ring-brass-200 md:flex-row md:items-center md:p-7">
                            <div class="flex-1">
                                <span class="rounded-md bg-brass-400 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-navy-950">{{ $tag }}</span>
                                <h2 class="mt-3 text-lg font-extrabold text-navy-950">{{ $noticeTitle }}</h2>
                                <p class="mt-1 text-sm leading-relaxed text-navy-500">{{ $text }}</p>
                            </div>
                            <x-button :href="$href" size="lg" class="shrink-0 uppercase tracking-wider">{{ $cta }}</x-button>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($offers->isNotEmpty())
                <div class="mt-10 flex items-end justify-between gap-4">
                    <h2 class="font-display text-2xl text-navy-950">Trip offers</h2>
                    <a href="{{ route('captain.offers.index') }}" class="text-sm font-bold text-brass-600 hover:text-brass-700">All offers</a>
                </div>
                <div class="mt-4 space-y-4">
                    @foreach ($offers as $trip)
                        @include('captain.partials.trip-card')
                    @endforeach
                </div>
            @endif

            <div class="mt-10 flex items-end justify-between gap-4">
                <h2 class="font-display text-2xl text-navy-950">Next trips</h2>
                <a href="{{ route('captain.trips.index') }}" class="text-sm font-bold text-brass-600 hover:text-brass-700">All trips</a>
            </div>
            <div class="mt-4 space-y-4">
                @forelse ($upcoming as $trip)
                    @include('captain.partials.trip-card')
                @empty
                    <div class="rounded-[2rem] border-2 border-dashed border-navy-200 bg-white px-6 py-12 text-center">
                        <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-navy-50 text-navy-400"><i data-lucide="ship-wheel" class="h-7 w-7"></i></span>
                        <h3 class="mt-4 font-display text-2xl text-navy-950">No trips yet</h3>
                        <p class="mx-auto mt-2 max-w-md text-sm text-navy-500">Trip offers appear here and in your email. Keep your days off up to date so you only get trips you can take.</p>
                    </div>
                @endforelse
            </div>

            <div class="mt-10 grid gap-5 md:grid-cols-2">
                <div class="rounded-3xl bg-white p-6 shadow-xs ring-1 ring-navy-100">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-bold text-navy-950">Notifications</h2>
                        <a href="{{ route('captain.notifications') }}" class="text-xs font-bold text-brass-600 hover:text-brass-700">See all</a>
                    </div>
                    <ul class="mt-4 divide-y divide-navy-100">
                        @forelse ($notifications as $note)
                            <li class="flex items-start gap-3 py-3">
                                <span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-red-500' => $note->read_at === null, 'bg-navy-200' => $note->read_at !== null])></span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-navy-950">{{ $note->data['title'] ?? 'Update' }}</span>
                                    <span class="block truncate text-xs text-navy-500">{{ $note->data['body'] ?? '' }}</span>
                                </span>
                            </li>
                        @empty
                            <li class="py-3 text-sm text-navy-500">Nothing new.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="grid gap-5 sm:grid-cols-2 md:grid-cols-1">
                    @foreach ([
                        ['calendar-x', 'Availability', 'Mark the days you can\'t work.', route('captain.availability')],
                        ['user-round', 'Profile & license', 'Your bio, photo and license details.', route('captain.profile')],
                    ] as [$icon, $tileTitle, $text, $href])
                        <a href="{{ $href }}" class="group flex items-center gap-5 rounded-3xl bg-white p-6 shadow-xs ring-1 ring-navy-100 transition hover:-translate-y-1 hover:shadow-card">
                            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-brass-100 text-brass-700 transition group-hover:bg-brass-400 group-hover:text-navy-950"><i data-lucide="{{ $icon }}" class="h-5 w-5"></i></span>
                            <span><span class="block font-bold text-navy-950">{{ $tileTitle }}</span><span class="mt-0.5 block text-sm text-navy-500">{{ $text }}</span></span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </x-captain.shell>
@endsection
