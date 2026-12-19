@extends('layouts.admin', ['title' => 'Dashboard', 'active' => 'dashboard'])

{{--
    Admin home (PLAN §12, redesigned in 10.B.1). Top to bottom: a greeting with what needs the admin and quick
    actions; this month's numbers; "Needs attention" — the to-do list, most urgent first, each with one line on what
    to do (AdminSummary::actions, the same list as the sidebar counts); the last 30 days (DashboardTrend, an SVG drawn
    here: no script, nothing for the CSP); the next 7 days' trips; on the side the withdrawals waiting, the fleet and
    catalog, the recent activity and a tip. All real data.
--}}
@php
    $tz = config('app.display_timezone');
    $greeting = $now->hour < 12 ? 'Good morning' : ($now->hour < 18 ? 'Good afternoon' : 'Good evening');

    // What each to-do means, in plain words, and the order they are worked in (guests and money first).
    $guidance = [
        'Refunds to approve' => 'Guests cancelled and asked for their money back — approve or decline each one.',
        'Trips without a captain' => 'Upcoming trips that still need a captain — send offers or assign one.',
        'Offers expired, no captain' => 'No captain accepted in time — assign one yourself.',
        'Open complaints' => 'A guest reported a problem; the owner\'s money for that trip waits for your decision.',
        'Withdrawals to approve' => 'Owners asked to be paid — approve, or hold with a reason.',
        'New messages' => 'Contact form messages waiting for a reply.',
        'Trips not acknowledged' => 'The captain hasn\'t confirmed they saw the trip yet — a quick call helps.',
        'Listings to review' => 'Owners are waiting for approval before their boat goes live.',
        'Captain applications' => 'New captains waiting for your review.',
        'License changes to review' => 'A captain updated their license — check the new details.',
    ];
    $priority = array_keys($guidance);
    $rank = fn (array $action) => ($found = array_search($action[1], $priority, true)) === false ? count($priority) : $found;
    $todo = collect($actions)->filter(fn ($action) => $action[2] > 0)->sortBy($rank)->values();
    $clear = collect($actions)->filter(fn ($action) => $action[2] === 0)->values();
    $waiting = $todo->sum(fn ($action) => $action[2]);

    // The 30-day chart: one bar per Chicago day, today in navy.
    $chartW = 600;
    $chartH = 150;
    $count = count($trend['days']);
    $gap = 4;
    $barW = $count > 0 ? ($chartW - $gap * ($count - 1)) / $count : 0;
    $revenueChange = App\Support\Admin\DashboardTrend::change($trend['revenue'], $trend['previous_revenue']);
    $bookingsChange = App\Support\Admin\DashboardTrend::change($trend['bookings'], $trend['previous_bookings']);

    // The next 7 days (today first), with each day's confirmed trips.
    $byDay = $agenda->groupBy(fn ($booking) => $booking->starts_at->setTimezone($tz)->toDateString());
    $week = collect(range(0, 6))->map(fn (int $offset) => $now->startOfDay()->addDays($offset));

    $kpis = [
        ['Trips today', $stats['today'], $stats['next7'].' more in the next 7 days', 'sailboat', route('admin.bookings.index', ['when' => 'upcoming'])],
        ['Revenue this month', money($stats['month_gross'], 'never'), 'Card payments received, before refunds', 'trending-up', route('admin.finance.index')],
        ['Our commission this month', money($stats['month_commission'], 'never'), 'Our share on owner boats', 'percent', route('admin.finance.index')],
        ['Bookings', array_sum($stats['by_status']), $stats['by_status']['confirmed'].' confirmed · '.$stats['by_status']['completed'].' completed · '.$stats['by_status']['cancelled'].' cancelled', 'calendar-check', route('admin.bookings.index')],
    ];
    $quick = [
        ['plus', 'Add a boat', route('admin.boats.create')],
        ['tag', 'New promo', route('admin.promo-codes.create')],
        ['inbox', 'Inbox', route('admin.inbox.index')],
        ['calendar-check', 'All bookings', route('admin.bookings.index')],
    ];
@endphp

@section('content')
    {{-- Greeting --}}
    <section class="relative overflow-hidden rounded-[1.75rem] bg-navy-950 p-6 text-white shadow-card md:p-8">
        <div class="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full bg-brass-400/15 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-32 left-1/3 h-72 w-72 rounded-full bg-brass-400/10 blur-3xl" aria-hidden="true"></div>
        <div class="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
            <div class="min-w-0">
                <p class="text-[11px] font-bold uppercase tracking-[0.25em] text-brass-300">{{ $now->format('l, F j') }} · Chicago time</p>
                <h1 class="mt-3 font-display text-3xl leading-tight md:text-4xl">{{ $greeting }}, {{ auth()->user()->first_name }}</h1>
                <p class="mt-2 max-w-xl text-sm leading-relaxed text-white/70">
                    @if ($todo->isEmpty())
                        Everything is up to date — no decisions are waiting for you.
                    @else
                        {{ $waiting }} {{ Str::plural('item', $waiting) }} in {{ $todo->count() }} {{ Str::plural('task', $todo->count()) }} need you. Start at the top of <a href="#needs-attention" class="font-bold text-brass-300 underline-offset-2 hover:underline">Needs attention</a> — the most urgent is first.
                    @endif
                </p>
            </div>
            <nav class="grid shrink-0 grid-cols-2 gap-2 sm:flex sm:flex-wrap" aria-label="Quick actions">
                @foreach ($quick as [$icon, $label, $url])
                    <a href="{{ $url }}" class="inline-flex items-center justify-center gap-2 rounded-full bg-white/10 px-4 py-2.5 text-sm font-bold text-white ring-1 ring-white/15 transition hover:bg-brass-400 hover:text-navy-950 hover:ring-brass-400"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i>{{ $label }}</a>
                @endforeach
            </nav>
        </div>
    </section>

    {{-- This month --}}
    <div class="mt-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        @foreach ($kpis as [$label, $value, $note, $icon, $url])
            <a href="{{ $url }}" class="group block min-w-0 rounded-2xl bg-white p-4 shadow-xs ring-1 ring-navy-100 transition hover:-translate-y-0.5 hover:shadow-card sm:p-5">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.15em] text-navy-400">{{ $label }}</p>
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brass-100 text-brass-700 transition group-hover:bg-brass-400 group-hover:text-navy-950"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></span>
                </div>
                <p class="mt-2 break-words text-2xl font-extrabold tracking-tight text-navy-950 sm:text-3xl">{{ $value }}</p>
                <p class="mt-1 text-xs text-navy-500">{{ $note }}</p>
            </a>
        @endforeach
    </div>
    <p class="mt-2 text-xs text-navy-400">"This month" is the calendar month in Chicago time. Revenue counts card payments by the day they were paid; refunds show in Finance.</p>

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-6">
            {{-- Needs attention --}}
            <section id="needs-attention" class="scroll-mt-24 rounded-2xl bg-white shadow-xs ring-1 ring-navy-100">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-navy-100 px-5 py-4">
                    <div>
                        <h2 class="text-base font-extrabold text-navy-950">Needs attention</h2>
                        <p class="text-xs text-navy-500">Your to-do list, most urgent first. Open one, decide, and it leaves the list.</p>
                    </div>
                    <x-admin.pill :tone="$todo->isEmpty() ? 'success' : 'warning'">{{ $todo->isEmpty() ? 'All clear' : $waiting.' waiting' }}</x-admin.pill>
                </div>
                <div class="p-3 sm:p-4">
                    @if ($todo->isEmpty())
                        <div class="flex items-center gap-4 rounded-xl bg-emerald-50 p-4 ring-1 ring-emerald-100">
                            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-emerald-100 text-emerald-700"><i data-lucide="circle-check" class="h-5 w-5"></i></span>
                            <div><p class="font-bold text-navy-950">You're all caught up</p><p class="text-sm text-navy-500">New requests, reports and messages show up here the moment they arrive.</p></div>
                        </div>
                    @else
                        <ol class="space-y-1">
                            @foreach ($todo as [$icon, $label, $taskCount, $url])
                                <li>
                                    <a href="{{ $url }}" class="group flex items-center gap-4 rounded-xl p-3 transition hover:bg-shell">
                                        <span class="relative grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-700 transition group-hover:bg-amber-400 group-hover:text-navy-950"><i data-lucide="{{ $icon }}" class="h-5 w-5"></i></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-bold text-navy-950">{{ $label }}</span>
                                            <span class="block text-xs leading-relaxed text-navy-500">{{ $guidance[$label] ?? '' }}</span>
                                        </span>
                                        <span class="shrink-0 text-right">
                                            <span class="block text-2xl font-extrabold leading-none text-navy-950">{{ $taskCount }}</span>
                                            <span class="mt-1 inline-flex items-center gap-1 text-xs font-bold text-brass-600 group-hover:text-brass-700">Open<i data-lucide="arrow-right" class="h-3.5 w-3.5 transition group-hover:translate-x-0.5"></i></span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                    @if ($clear->isNotEmpty())
                        <div class="mt-3 border-t border-navy-100 px-1 pt-3">
                            <p class="text-[11px] font-bold uppercase tracking-[0.15em] text-navy-400">Nothing waiting</p>
                            <ul class="mt-2 flex flex-wrap gap-2">
                                @foreach ($clear as [$icon, $label, $taskCount, $url])
                                    <li><a href="{{ $url }}" class="inline-flex items-center gap-1.5 rounded-full bg-navy-50 px-3 py-1.5 text-xs font-semibold text-navy-600 transition hover:bg-navy-100 hover:text-navy-950"><i data-lucide="check" class="h-3.5 w-3.5 text-emerald-600"></i>{{ $label }}</a></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            </section>

            {{-- Last 30 days --}}
            <section class="rounded-2xl bg-white shadow-xs ring-1 ring-navy-100">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-navy-100 px-5 py-4">
                    <div>
                        <h2 class="text-base font-extrabold text-navy-950">Last 30 days</h2>
                        <p class="text-xs text-navy-500">Each bar is one day's card payments (Chicago time). Point at a bar to see the day.</p>
                    </div>
                    <div class="flex items-center gap-4">
                        <a href="{{ route('admin.reports.index', ['period' => 'last-30']) }}" class="text-sm font-bold text-brass-600 hover:text-brass-700">Reports</a>
                        <a href="{{ route('admin.finance.index') }}" class="text-sm font-bold text-brass-600 hover:text-brass-700">Finance</a>
                    </div>
                </div>
                <div class="p-5">
                    <dl class="grid grid-cols-2 gap-4">
                        @foreach ([['Revenue', money($trend['revenue'], 'never'), $revenueChange], ['Trips booked', $trend['bookings'], $bookingsChange]] as [$label, $value, $change])
                            <div>
                                <dt class="text-[11px] font-bold uppercase tracking-[0.15em] text-navy-400">{{ $label }}</dt>
                                <dd class="mt-1 flex flex-wrap items-baseline gap-2">
                                    <span class="text-2xl font-extrabold text-navy-950">{{ $value }}</span>
                                    @if ($change)
                                        <span @class(['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-bold', 'bg-emerald-100 text-emerald-800' => str_starts_with($change, '+'), 'bg-red-100 text-red-700' => ! str_starts_with($change, '+')])><i data-lucide="{{ str_starts_with($change, '+') ? 'trending-up' : 'trending-down' }}" class="h-3 w-3"></i>{{ $change }}</span>
                                        <span class="text-[11px] text-navy-400">vs the 30 days before</span>
                                    @else
                                        <span class="text-[11px] text-navy-400">nothing to compare with yet</span>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    <div class="mt-5">
                        <svg viewBox="0 0 {{ $chartW }} {{ $chartH }}" preserveAspectRatio="none" class="h-40 w-full" role="img" aria-label="Card payments per day, last 30 days: {{ money($trend['revenue'], 'never') }} in total">
                            @foreach ([0.25, 0.5, 0.75] as $line)
                                <line x1="0" x2="{{ $chartW }}" y1="{{ round($chartH * $line, 1) }}" y2="{{ round($chartH * $line, 1) }}" class="stroke-navy-100" stroke-width="1" vector-effect="non-scaling-stroke" />
                            @endforeach
                            @foreach ($trend['days'] as $i => $day)
                                @php
                                    $barH = $trend['max_revenue'] > 0 && $day['revenue'] > 0 ? max(3, ($day['revenue'] / $trend['max_revenue']) * ($chartH - 6)) : 2;
                                    $isToday = $loop->last;
                                @endphp
                                <rect x="{{ round($i * ($barW + $gap), 2) }}" y="{{ round($chartH - $barH, 2) }}" width="{{ round($barW, 2) }}" height="{{ round($barH, 2) }}" rx="2"
                                      @class(['transition-opacity hover:opacity-80', 'fill-navy-950' => $isToday && $day['revenue'] > 0, 'fill-brass-400' => ! $isToday && $day['revenue'] > 0, 'fill-navy-100' => $day['revenue'] === 0])>
                                    <title>{{ $day['label'] }} · {{ money($day['revenue'], 'never') }} · {{ $day['bookings'] }} {{ Str::plural('trip', $day['bookings']) }} booked</title>
                                </rect>
                            @endforeach
                        </svg>
                        <div class="mt-2 flex justify-between text-[11px] font-semibold text-navy-400">
                            <span>{{ $trend['days'][0]['label'] ?? '' }}</span>
                            <span>{{ $trend['days'][intdiv($count, 2)]['label'] ?? '' }}</span>
                            <span>Today</span>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Next 7 days --}}
            <section class="rounded-2xl bg-white shadow-xs ring-1 ring-navy-100">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-navy-100 px-5 py-4">
                    <div>
                        <h2 class="text-base font-extrabold text-navy-950">Next 7 days</h2>
                        <p class="text-xs text-navy-500">Confirmed trips, today first. A trip with no captain is marked — open it to assign one.</p>
                    </div>
                    <a href="{{ route('admin.bookings.index', ['when' => 'upcoming']) }}" class="text-sm font-bold text-brass-600 hover:text-brass-700">View all</a>
                </div>
                <div class="p-5">
                    <ol class="grid grid-cols-7 gap-1.5 sm:gap-2" aria-label="Trips per day">
                        @foreach ($week as $day)
                            @php
                                $dayTrips = $byDay->get($day->toDateString(), collect())->count();
                            @endphp
                            <li @class(['rounded-xl px-1 py-2.5 text-center ring-1', 'bg-navy-950 text-white ring-navy-950' => $loop->first, 'bg-white ring-navy-100' => ! $loop->first])>
                                <span @class(['block text-[10px] font-bold uppercase tracking-wider', 'text-brass-300' => $loop->first, 'text-navy-400' => ! $loop->first])>{{ $loop->first ? 'Today' : $day->format('D') }}</span>
                                <span @class(['mt-0.5 block text-lg font-extrabold', 'text-navy-950' => ! $loop->first])>{{ $day->format('j') }}</span>
                                <span @class(['mt-1 inline-block min-w-6 rounded-full px-1.5 text-[11px] font-bold', 'bg-brass-400 text-navy-950' => $dayTrips > 0, 'text-navy-300' => $dayTrips === 0 && ! $loop->first, 'text-white/40' => $dayTrips === 0 && $loop->first])><span class="sr-only">{{ $day->format('l') }}: </span>{{ $dayTrips }}<span class="sr-only"> {{ Str::plural('trip', $dayTrips) }}</span></span>
                            </li>
                        @endforeach
                    </ol>

                    @if ($agenda->isEmpty())
                        <p class="mt-5 rounded-xl bg-shell p-4 text-center text-sm text-navy-500">No confirmed trips in the next 7 days.</p>
                    @else
                        <div class="mt-5 space-y-5">
                            @foreach ($byDay as $date => $trips)
                                @php
                                    $dayDate = Carbon\CarbonImmutable::parse($date, $tz);
                                @endphp
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-[0.15em] text-navy-400">{{ $dayDate->isSameDay($now) ? 'Today' : ($dayDate->isSameDay($now->addDay()) ? 'Tomorrow' : $dayDate->format('l')) }} · {{ $dayDate->format('M j') }}</p>
                                    <ul class="mt-2 divide-y divide-navy-100 rounded-xl ring-1 ring-navy-100">
                                        @foreach ($trips as $b)
                                            @php
                                                $starts = $b->starts_at->setTimezone($tz);
                                            @endphp
                                            <li>
                                                <a href="{{ route('admin.bookings.show', $b->reference) }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 transition hover:bg-shell sm:flex-nowrap">
                                                    <span class="w-20 shrink-0"><span class="block font-extrabold text-navy-950">{{ $starts->format('g:i A') }}</span><span class="block text-[11px] text-navy-400">{{ $b->hours }} {{ Str::plural('hour', $b->hours) }}</span></span>
                                                    {{-- Phones: time, captain and total on the first line, the boat and guest under it. --}}
                                                    <span class="order-last w-full min-w-0 sm:order-none sm:w-auto sm:flex-1"><span class="block truncate font-semibold text-navy-900">{{ $b->boat?->title ?? '—' }}</span><span class="block truncate text-xs text-navy-500">{{ $b->experience?->name ?? 'Private charter' }} · {{ $b->guests }} guests · {{ trim($b->contact_first_name.' '.$b->contact_last_name) ?: 'Guest' }}</span></span>
                                                    <span class="ml-auto shrink-0 sm:ml-0">
                                                        @if ($b->captain)
                                                            <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-navy-600"><i data-lucide="ship-wheel" class="h-3.5 w-3.5 text-brass-500"></i>{{ $b->captain->name }}</span>
                                                        @elseif ($b->captain_source === App\Enums\CaptainSource::Owner)
                                                            <span class="text-xs text-navy-500">Owner captains</span>
                                                        @else
                                                            <x-admin.pill tone="warning">Not assigned</x-admin.pill>
                                                        @endif
                                                    </span>
                                                    <span class="shrink-0 text-right font-bold text-navy-950 sm:w-20">{{ money($b->total_cents, 'never') }}</span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                        @if ($agenda->count() >= 30)
                            <p class="mt-4 text-xs text-navy-500">Showing the first 30 trips — <a href="{{ route('admin.bookings.index', ['when' => 'upcoming']) }}" class="font-bold text-brass-600 hover:text-brass-700">see every upcoming trip</a>.</p>
                        @endif
                    @endif
                </div>
            </section>
        </div>

        <div class="min-w-0 space-y-6">
            <x-admin.card title="Withdrawals waiting">
                @if ($withdrawals->isEmpty())
                    <p class="text-sm text-navy-500">No withdrawals waiting. Owners' requests appear here to approve.</p>
                @else
                    <ul class="space-y-3">
                        @foreach ($withdrawals as $w)
                            <li class="flex items-center justify-between gap-3">
                                <div class="min-w-0"><p class="truncate text-sm font-bold text-navy-950">{{ $w->payee?->name ?? 'Closed account' }}</p><p class="text-xs text-navy-400">{{ $w->reference }} · {{ $w->requested_at->diffForHumans() }}</p></div>
                                <div class="text-right"><p class="text-sm font-extrabold text-navy-950">{{ money($w->amount_cents, 'always') }}</p><x-admin.pill :tone="$w->status->tone()">{{ $w->status === App\Enums\PayoutStatus::Requested ? 'To approve' : $w->status->label() }}</x-admin.pill></div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <a href="{{ route('admin.payouts.index') }}" class="mt-4 inline-flex items-center gap-1 text-sm font-bold text-brass-600 hover:text-brass-700">Review payouts <i data-lucide="arrow-right" class="h-4 w-4"></i></a>
            </x-admin.card>

            <x-admin.card title="Fleet & catalog">
                <ul class="divide-y divide-navy-100">
                    @foreach ([
                        ['sailboat', 'Live boats', $fleet['live'], route('admin.boats.index', ['status' => 'published']), false],
                        ['eye-off', 'Shown as Unavailable', $fleet['unavailable'], route('admin.boats.index', ['bookable' => 'no']), false],
                        ['pause', 'Hidden or draft', $fleet['hidden'], route('admin.boats.index', ['status' => 'hidden']), false],
                        ['clipboard-check', 'Owner boats in review', $fleet['review'], route('admin.boats.index', ['status' => 'review']), $fleet['review'] > 0],
                        ['sparkles', 'Experiences offered', $fleet['experiences'], route('admin.experiences.index'), false],
                        ['ship-wheel', 'Active captains', $fleet['captains'], route('admin.captains.index', ['status' => 'active']), false],
                        ['triangle-alert', 'Licenses expiring (30 days)', $fleet['licenses'], route('admin.captains.index', ['license' => 'expiring']), $fleet['licenses'] > 0],
                    ] as [$icon, $label, $fleetCount, $url, $warn])
                        <li>
                            <a href="{{ $url }}" class="-mx-2 flex items-center gap-3 rounded-lg px-2 py-2.5 transition hover:bg-shell">
                                <span @class(['grid h-8 w-8 shrink-0 place-items-center rounded-lg', 'bg-amber-100 text-amber-700' => $warn, 'bg-navy-50 text-navy-500' => ! $warn])><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></span>
                                <span class="min-w-0 flex-1 text-sm font-semibold text-navy-700">{{ $label }}</span>
                                <span @class(['text-sm font-extrabold', 'text-amber-700' => $warn, 'text-navy-950' => ! $warn])>{{ $fleetCount }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </x-admin.card>

            <x-admin.card title="Recent activity">
                @if ($activity->isEmpty())
                    <p class="text-sm text-navy-500">Nothing recorded yet. Every change made in the admin is listed here.</p>
                @else
                    <ol class="space-y-4">
                        @foreach ($activity as $entry)
                            <li class="flex gap-3">
                                <span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-navy-300' => ! $entry->actor, 'bg-brass-400' => $entry->actor])></span>
                                {{-- The audit code ("boat.listing_started") in words: "Boat listing started". --}}
                                <div class="min-w-0"><p class="text-sm font-semibold text-navy-900">{{ Str::ucfirst(str_replace(['.', '_', '-'], ' ', $entry->action)) }}</p>@if ($entry->reason)<p class="truncate text-xs text-navy-500">{{ $entry->reason }}</p>@endif<p class="text-[11px] text-navy-400">{{ $entry->actor?->name ?? 'System' }} · {{ $entry->created_at->diffForHumans() }}</p></div>
                            </li>
                        @endforeach
                    </ol>
                @endif
                <a href="{{ route('admin.audit.index') }}" class="mt-4 inline-flex items-center gap-1 text-sm font-bold text-brass-600 hover:text-brass-700">Full audit log <i data-lucide="arrow-right" class="h-4 w-4"></i></a>
            </x-admin.card>

            <div class="rounded-2xl bg-brass-50 p-5 ring-1 ring-brass-200">
                <p class="flex items-center gap-2 text-sm font-extrabold text-navy-950"><i data-lucide="lightbulb" class="h-4 w-4 text-brass-600"></i>Tip</p>
                <p class="mt-1.5 text-sm leading-relaxed text-navy-600">Find any booking from the search bar at the top — type its reference (like CYB-7K3P9Q) or the guest's name.</p>
            </div>
        </div>
    </div>
@endsection
