@extends('layouts.app', ['page' => 'home'])

@php
    $business = site();

    // Curated home-page copy (Phase 10.C: editable "home sections"). Photos since 10.A: free stock (Unsplash License).
    $destinations = [
        ['slug' => 'playpen', 'label' => 'Swim & Party', 'title' => 'The Playpen', 'text' => "Anchor, float and swim at Chicago's favorite on-the-water hangout.", 'image' => 'images/site/group-boat.webp', 'alt' => 'A yacht anchored among boats in the Chicago Playpen'],
        ['slug' => 'river', 'label' => 'Sightseeing', 'title' => 'Chicago River', 'text' => 'Cruise the canyon of skyscrapers on a private architecture tour.', 'image' => 'images/site/river-tour.webp', 'alt' => 'A tour boat on the Chicago River between skyscrapers'],
        ['slug' => 'fireworks', 'label' => 'Wed & Sat nights', 'title' => 'Navy Pier Fireworks', 'text' => 'Front-row, private seats to the summer fireworks show.', 'image' => 'images/exp-fireworks.jpg', 'alt' => 'Couple watching fireworks over the water'],
    ];
    $occasions = [
        ['slug' => 'celebration', 'text' => 'Décor, champagne flutes and a celebration playlist, ready when you board.', 'image' => 'images/site/yacht-party.webp'],
        ['slug' => 'corporate', 'text' => 'Client entertaining and team events with catering coordination and invoicing.', 'image' => 'images/site/wine-boat.webp'],
        ['slug' => 'proposal', 'text' => 'Roses, champagne and a private sunset route planned down to the minute.', 'image' => 'images/site/couple-boat.webp'],
        ['slug' => 'sunset', 'text' => 'Golden hour on the lake as the city lights flicker on.', 'image' => 'images/site/skyline-dusk.webp'],
        ['slug' => 'private', 'text' => 'Your yacht, your route — skyline, beaches or simply open water.', 'image' => 'images/site/sailboat-sunset.webp'],
    ];
    $experienceNames = $experiences->pluck('name', 'slug');
    // Only tiles whose experience is live: hiding or trashing one in the admin removes its tile (PLAN 3.5).
    $destinations = array_values(array_filter($destinations, fn (array $tile) => $experienceNames->has($tile['slug'])));
    $occasions = array_values(array_filter($occasions, fn (array $tile) => $experienceNames->has($tile['slug'])));
    $whyUs = [
        ['icon' => 'ship-wheel', 'title' => 'Captain included', 'text' => 'Every package comes with a licensed, background-checked captain. No extra hiring.'],
        ['icon' => 'cloud-sun', 'title' => 'Weather guarantee', 'text' => 'If the captain calls it, you reschedule free or get a full refund.'],
        ['icon' => 'badge-dollar-sign', 'title' => 'Transparent pricing', 'text' => 'See your full total before checkout — charter, captain, fees and tax.'],
        ['icon' => 'zap', 'title' => 'Instant booking', 'text' => 'Live calendar, real time slots, and instant confirmation in under 3 minutes.'],
    ];
    $steps = [
        ['icon' => 'search', 'title' => 'Find your yacht', 'text' => 'Search the fleet by date and group size. Add a Chicago experience like sunset, the Playpen or fireworks if you like.'],
        ['icon' => 'calendar-check', 'title' => 'Pick date, time & duration', 'text' => 'Right on the yacht page: live availability on the calendar, then a departure time that works for you.'],
        ['icon' => 'anchor', 'title' => 'Check out & set sail', 'text' => 'Pay securely at checkout and you are booked at once. Your captain meets you at the dock — just bring the crew.'],
    ];
    $tabOn = 'rounded-full bg-navy-950 px-5 py-2.5 text-sm font-bold text-white';
    $tabOff = 'rounded-full border border-navy-200 px-5 py-2.5 text-sm font-bold text-navy-700 hover:border-navy-950';
@endphp

@section('content')
    {{-- ============================== HERO (background video, 10.A) ============================== --}}
    <section class="relative isolate flex min-h-[100svh] flex-col overflow-hidden bg-navy-950">
        <video id="hero-video" class="hero-video absolute inset-0 -z-20 h-full w-full object-cover" autoplay muted loop playsinline preload="metadata" poster="{{ asset('images/site/hero-poster.webp') }}" aria-hidden="true">
            <source src="{{ asset('video/hero-chicago-360.mp4') }}" type="video/mp4" media="(max-width: 767px)">
            <source src="{{ asset('video/hero-chicago-720.mp4') }}" type="video/mp4">
        </video>
        <div class="absolute inset-0 -z-10 bg-gradient-to-b from-navy-950/80 via-navy-950/30 to-navy-950/95"></div>
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_center,transparent_35%,rgba(7,17,30,.6)_100%)]"></div>

        <div class="container flex flex-1 flex-col items-center justify-center pb-8 pt-40 text-center md:pt-40">
            <p class="reveal inline-flex items-center gap-3 rounded-full border border-white/20 bg-white/5 px-4 py-2 text-[10px] font-bold uppercase tracking-[0.2em] text-brass-200 backdrop-blur sm:text-[11px] sm:tracking-[0.3em]">
                <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-brass-300 opacity-60"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-brass-300"></span></span>
                Chicago's Premier Yacht Charters
            </p>
            <h1 class="reveal mt-6 max-w-5xl font-display text-[2.6rem] leading-[1.05] text-white sm:text-6xl sm:leading-none lg:text-[5.25rem]" data-delay="1">
                Your Private Yacht <br class="hidden sm:block"><em class="font-medium text-brass-300">on Lake Michigan</em>
            </h1>
            <p class="reveal mx-auto mt-5 max-w-2xl text-base leading-relaxed text-white/80 sm:text-lg sm:leading-7" data-delay="2">
                Skyline sunsets, Playpen swim parties, Navy Pier fireworks and river architecture cruises. Every package includes a licensed captain — for groups of 2 to 80, seven days a week.
            </p>
            <div class="reveal mt-8 flex flex-col items-center gap-3 sm:flex-row" data-delay="3">
                <a href="{{ route('yachts.index') }}" class="group inline-flex items-center gap-2 rounded-full bg-brass-400 px-8 py-4 text-sm font-bold text-navy-950 shadow-glow transition hover:-translate-y-0.5 hover:bg-brass-300">Book Your Yacht <i data-lucide="arrow-right" class="h-4 w-4 transition group-hover:translate-x-1"></i></a>
                <a href="#experiences" class="inline-flex items-center gap-2 rounded-full border border-white/30 bg-white/5 px-8 py-4 text-sm font-bold text-white backdrop-blur transition hover:bg-white hover:text-navy-950">Explore Experiences</a>
                <a href="tel:{{ $business['phone_href'] }}" class="inline-flex items-center gap-2 px-4 py-4 text-sm font-bold text-white/85 hover:text-white"><i data-lucide="phone" class="h-4 w-4 text-brass-300"></i>{{ $business['phone'] }}</a>
            </div>
        </div>

        {{-- Quick booking bar: a plain GET form (works without JS); JS turns the fields into the site's own dropdown,
             calendar and guest counter (ui/select-menu.js, ui/date-picker.js, ui/stepper.js). --}}
        <div class="container relative pb-6 md:pb-10">
            <form action="{{ route('yachts.index') }}" method="get" data-quick-book class="reveal relative z-20 mx-auto grid max-w-5xl gap-2 rounded-[1.75rem] border border-white/15 bg-white/10 p-2 shadow-2xl backdrop-blur-xl md:grid-cols-[1.3fr_1fr_0.9fr_auto]" data-delay="4">
                <div class="flex items-center gap-3 rounded-2xl bg-white px-4 py-3 text-left transition focus-within:ring-2 focus-within:ring-brass-400" data-field>
                    <i data-lucide="compass" class="h-5 w-5 shrink-0 text-brass-500"></i>
                    <div class="min-w-0 flex-1">
                        <label for="qb-experience" class="block text-[10px] font-bold uppercase tracking-[0.2em] text-navy-400">Experience</label>
                        <select id="qb-experience" name="experience" data-select-menu class="w-full cursor-pointer bg-transparent text-sm font-semibold text-navy-950 focus:outline-hidden">
                            <option value="">Any experience</option>
                            @foreach ($experiences as $experience)
                                <option value="{{ $experience->slug }}">{{ $experience->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="flex items-center gap-3 rounded-2xl bg-white px-4 py-3 text-left transition focus-within:ring-2 focus-within:ring-brass-400" data-field>
                    <i data-lucide="calendar-days" class="h-5 w-5 shrink-0 text-brass-500"></i>
                    <div class="min-w-0 flex-1">
                        <label for="qb-date" class="block text-[10px] font-bold uppercase tracking-[0.2em] text-navy-400">Date</label>
                        <input id="qb-date" type="date" name="date" min="{{ $today }}" data-date-picker data-placeholder="Add a date" class="w-full cursor-pointer bg-transparent text-sm font-semibold text-navy-950 focus:outline-hidden">
                    </div>
                </div>
                <div class="flex items-center gap-3 rounded-2xl bg-white px-4 py-3 text-left" data-stepper data-unit="guest">
                    <i data-lucide="users" class="h-5 w-5 shrink-0 text-brass-500"></i>
                    <div class="min-w-0 flex-1">
                        <span class="block text-[10px] font-bold uppercase tracking-[0.2em] text-navy-400">Guests</span>
                        <input type="number" name="guests" value="6" data-min="1" data-max="80" min="1" max="80" class="sr-only" aria-label="Guests">
                        <span data-stepper-label class="block text-sm font-semibold text-navy-950">6 guests</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <button type="button" data-step="-1" class="grid h-8 w-8 place-items-center rounded-full border border-navy-200 text-navy-700 transition hover:border-navy-950 hover:text-navy-950 disabled:opacity-30" aria-label="Fewer guests"><i data-lucide="minus" class="h-3.5 w-3.5"></i></button>
                        <button type="button" data-step="1" class="grid h-8 w-8 place-items-center rounded-full border border-navy-200 text-navy-700 transition hover:border-navy-950 hover:text-navy-950 disabled:opacity-30" aria-label="More guests"><i data-lucide="plus" class="h-3.5 w-3.5"></i></button>
                    </div>
                </div>
                <button type="submit" class="group inline-flex items-center justify-center gap-2 rounded-2xl bg-brass-400 px-7 py-4 text-sm font-bold text-navy-950 transition hover:bg-brass-300">
                    <i data-lucide="search" class="h-4 w-4 transition group-hover:scale-110"></i> Check Availability
                </button>
            </form>
            <div class="mt-5 hidden items-center justify-between text-white/60 md:flex">
                <button type="button" id="video-toggle" class="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.2em] hover:text-white" aria-label="Pause background video">
                    <i data-lucide="pause" class="h-4 w-4"></i><span>Pause video</span>
                </button>
                <a href="#fleet" class="flex flex-col items-center gap-2 text-[10px] font-bold uppercase tracking-[0.3em] hover:text-white">
                    <span class="relative h-9 w-5 rounded-full border border-white/40" aria-hidden="true"><span class="absolute left-1/2 top-1.5 h-2 w-1 -translate-x-1/2 animate-scroll-dot rounded-full bg-brass-300"></span></span>
                    Scroll
                </a>
                <p class="text-xs font-semibold uppercase tracking-[0.2em]">Departing daily · {{ $stats->last()->value }} Chicago harbors</p>
            </div>
        </div>
    </section>

    {{-- ============================== SOCIAL PROOF ============================== --}}
    <section class="relative z-10 border-b border-navy-100 bg-white">
        <div class="container grid items-center gap-8 py-10 lg:grid-cols-[1fr_2fr]">
            <div class="reveal flex items-center gap-5">
                <div class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl bg-navy-950 font-display text-2xl text-brass-300 shadow-card">{{ number_format($rating->value, 1) }}</div>
                <div>
                    <x-stars :rating="$rating->value" size="h-5 w-5" />
                    <p class="mt-1 text-sm font-semibold text-navy-700">
                        Rated {{ number_format($rating->value, 1) }}
                        @if ($rating->count !== '')
                            from <span class="text-navy-950">{{ $rating->count }}</span> guest reviews
                        @else
                            by our guests
                        @endif
                    </p>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-6 sm:grid-cols-4">
                @foreach ($stats as $stat)
                    <div class="reveal group" data-delay="{{ $loop->iteration }}">
                        <p class="font-display text-4xl text-navy-950 transition group-hover:text-brass-600"><span data-count="{{ $stat->value }}" data-suffix="{{ $stat->suffix }}">{{ number_format($stat->value).$stat->suffix }}</span></p>
                        <p class="mt-1 text-xs font-bold uppercase tracking-[0.18em] text-navy-400">{{ $stat->label }}</p>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="group/marquee relative overflow-hidden border-t border-navy-100 bg-shell/60 py-5" aria-label="Trusted by Chicago teams">
            <div class="pointer-events-none absolute inset-y-0 left-0 z-10 w-28 bg-gradient-to-r from-white to-transparent"></div>
            <div class="pointer-events-none absolute inset-y-0 right-0 z-10 w-28 bg-gradient-to-l from-white to-transparent"></div>
            <div class="flex w-max animate-marquee items-center gap-14 whitespace-nowrap font-display text-xl text-navy-400 group-hover/marquee:[animation-play-state:paused]">
                @foreach ([false, true] as $duplicate)
                    <span class="font-sans text-xs font-bold uppercase tracking-[0.3em] text-brass-600" @if ($duplicate) aria-hidden="true" @endif>Trusted by Chicago teams</span>
                    @foreach ($trustedBy as $company)
                        <span class="transition hover:text-navy-950" @if ($duplicate) aria-hidden="true" @endif>{{ $company }}</span><span class="text-brass-400" aria-hidden="true">◆</span>
                    @endforeach
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============================== FEATURED FLEET (tabs) ============================== --}}
    <section id="fleet" class="scroll-mt-24 py-12 md:py-14">
        <div class="container">
            <div class="flex flex-col justify-between gap-6 md:flex-row md:items-end">
                <x-section-heading eyebrow="Our Fleet" class="reveal max-w-2xl" subtitle="From intimate sailboats for two to an 80-guest party catamaran — every yacht is inspected, insured and run by a licensed USCG captain.">
                    Find the right yacht <em>for your crew</em>
                </x-section-heading>
                <div class="reveal flex flex-wrap gap-2" role="tablist" aria-label="Filter fleet by group size" data-tabs data-tab-on="{{ $tabOn }}" data-tab-off="{{ $tabOff }}">
                    @foreach ($fleetTabs as $key => $tab)
                        <button type="button" role="tab" id="fleet-tab-{{ $key }}" aria-controls="fleet-panel-{{ $key }}"
                                aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}"
                                class="{{ $loop->first ? $tabOn : $tabOff }}">{{ $tab['label'] }}</button>
                    @endforeach
                </div>
            </div>
            @foreach ($fleetTabs as $key => $tab)
                <div id="fleet-panel-{{ $key }}" role="tabpanel" aria-labelledby="fleet-tab-{{ $key }}" class="mt-8 grid gap-6 md:grid-cols-2 lg:grid-cols-3 lg:gap-8" @unless ($loop->first) hidden @endunless>
                    @foreach ($tab['yachts'] as $yacht)
                        <x-yacht-card :yacht="$yacht" :delay="$loop->index" />
                    @endforeach
                </div>
            @endforeach
            <div class="reveal mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
                <x-button :href="route('yachts.index')" variant="outline" size="lg" icon="arrow-right">View the full fleet</x-button>
                <a href="{{ route('list-your-boat') }}" class="inline-flex items-center gap-2 px-4 py-3 text-sm font-bold text-navy-600 hover:text-navy-950"><i data-lucide="sailboat" class="h-4 w-4 text-brass-500"></i>Own a boat? List it with us</a>
            </div>
        </div>
    </section>

    {{-- ============================== EXPERIENCES ============================== --}}
    <section id="experiences" class="relative scroll-mt-20 overflow-hidden bg-navy-950 py-16 text-white md:py-24">
        <div class="pointer-events-none absolute -left-40 top-10 h-[30rem] w-[30rem] rounded-full bg-brass-400/10 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -right-40 bottom-0 h-[26rem] w-[26rem] rounded-full bg-sky-400/5 blur-3xl" aria-hidden="true"></div>
        <div class="container relative">
            <x-section-heading eyebrow="Experiences & Events" center dark class="reveal mx-auto max-w-3xl" subtitle="Pick a signature experience — we'll match you with the right yacht, the right route and the perfect departure time.">
                Chicago's best moments are <em>on the water</em>
            </x-section-heading>

            <div class="mt-10 grid gap-5 md:grid-cols-3 md:gap-6">
                @foreach ($destinations as $destination)
                    <a href="{{ route('yachts.index', ['experience' => $destination['slug']]) }}" @class(['reveal group relative block aspect-[4/5] overflow-hidden rounded-3xl ring-1 ring-white/10 transition duration-500 hover:-translate-y-1.5 hover:ring-brass-400/60 md:aspect-[3/4]', 'md:mt-10' => $loop->index === 1]) @if ($loop->index) data-delay="{{ $loop->index }}" @endif>
                        <img src="{{ asset($destination['image']) }}" alt="{{ $destination['alt'] }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition duration-[1.4s] group-hover:scale-110">
                        <div class="absolute inset-0 bg-gradient-to-t from-navy-950 via-navy-950/25 to-transparent transition duration-500 group-hover:from-navy-950/95"></div>
                        <span class="absolute left-5 top-5 rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider backdrop-blur">{{ $destination['label'] }}</span>
                        <span class="absolute right-5 top-5 grid h-10 w-10 translate-y-2 place-items-center rounded-full bg-brass-400 text-navy-950 opacity-0 transition duration-500 group-hover:translate-y-0 group-hover:opacity-100" aria-hidden="true"><i data-lucide="arrow-up-right" class="h-5 w-5"></i></span>
                        <div class="absolute inset-x-0 bottom-0 p-7">
                            <h3 class="font-display text-3xl">{{ $destination['title'] }}</h3>
                            <p class="mt-2 text-sm text-white/75">{{ $destination['text'] }}</p>
                            <span class="mt-5 inline-flex items-center gap-2 text-sm font-bold text-brass-300">Book this experience <i data-lucide="arrow-right" class="h-4 w-4 transition group-hover:translate-x-1"></i></span>
                        </div>
                    </a>
                @endforeach
            </div>

            {{-- Occasions: hovering a row shows its photo on the left (ui/motion.js, data-occasion-preview) --}}
            <div class="mt-12 grid gap-10 lg:grid-cols-[1fr_1.4fr] lg:gap-16" data-occasion-preview>
                <div class="reveal lg:sticky lg:top-28 lg:self-start" data-sticky-panel="release">
                    <p class="text-xs font-bold uppercase tracking-[0.3em] text-brass-300">Your Chicago Moment</p>
                    <h3 class="mt-4 font-display text-4xl leading-tight">Whatever you're celebrating, there's a yacht for it.</h3>
                    <p class="mt-4 text-white/65">Tell us the occasion and we'll handle the details — décor, catering, playlists and the perfect route.</p>
                    <div class="relative mt-8 aspect-[4/3] overflow-hidden rounded-3xl ring-1 ring-white/10">
                        <img data-preview-img src="{{ asset($occasions[0]['image'] ?? 'images/site/yacht-party.webp') }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition-opacity duration-500">
                        <img data-preview-img alt="" class="absolute inset-0 h-full w-full object-cover opacity-0 transition-opacity duration-500">
                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-navy-950/80 to-transparent p-5">
                            <p data-preview-caption class="font-display text-xl">{{ isset($occasions[0]) ? $experienceNames[$occasions[0]['slug']] : '' }}</p>
                        </div>
                    </div>
                </div>
                <div class="divide-y divide-white/10 border-y border-white/10">
                    @foreach ($occasions as $occasion)
                        <a href="{{ route('yachts.index', ['experience' => $occasion['slug']]) }}" data-preview-src="{{ asset($occasion['image']) }}" data-preview-caption="{{ $experienceNames[$occasion['slug']] }}" class="reveal group -mx-4 flex items-center gap-4 rounded-2xl px-4 py-6 transition hover:bg-white/5 md:gap-5">
                            <span class="w-12 shrink-0 font-display text-3xl text-white/25 transition group-hover:text-brass-300 md:w-16 md:text-4xl" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span>
                            <div class="flex-1">
                                <h4 class="font-display text-2xl transition group-hover:text-brass-300">{{ $experienceNames[$occasion['slug']] }}</h4>
                                <p class="mt-1 text-sm text-white/60">{{ $occasion['text'] }}</p>
                            </div>
                            <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full border border-white/20 transition group-hover:rotate-45 group-hover:border-brass-400 group-hover:bg-brass-400 group-hover:text-navy-950"><i data-lucide="arrow-up-right" class="h-5 w-5"></i></span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- ============================== WHY US ============================== --}}
    <section class="py-12 md:py-14">
        <div class="container grid items-center gap-12 lg:grid-cols-2 lg:gap-16">
            <div class="reveal relative">
                <div class="grid grid-cols-5 grid-rows-6 gap-4">
                    <img src="{{ asset('images/site/skyline-day.webp') }}" alt="The Chicago skyline across Lake Michigan" loading="lazy" class="col-span-3 row-span-6 h-full w-full rounded-3xl object-cover transition duration-700 hover:scale-[1.02]">
                    <img src="{{ asset('images/site/navy-pier.webp') }}" alt="Navy Pier and its Ferris wheel from above" loading="lazy" class="col-span-2 row-span-3 h-full w-full rounded-3xl object-cover transition duration-700 hover:scale-[1.03]">
                    <img src="{{ asset('images/site/friends-sailboat.webp') }}" alt="Friends enjoying drinks on a sailboat" loading="lazy" class="col-span-2 row-span-3 h-full w-full rounded-3xl object-cover transition duration-700 hover:scale-[1.03]">
                </div>
                <div class="absolute -bottom-6 left-6 flex items-center gap-4 rounded-2xl bg-white p-5 shadow-card md:left-10">
                    <span class="grid h-12 w-12 place-items-center rounded-full bg-brass-100 text-brass-700"><i data-lucide="shield-check" class="h-6 w-6"></i></span>
                    <div><p class="font-display text-xl text-navy-950">USCG Licensed</p><p class="text-xs font-semibold text-navy-400">Fully insured · Safety-certified</p></div>
                </div>
            </div>
            <div>
                <div class="reveal">
                    <x-section-heading eyebrow="Why Chicago Yacht Booking">
                        Local captains. <em>Honest pricing.</em> Zero hassle.
                    </x-section-heading>
                    <p class="mt-5 leading-relaxed text-navy-500">We're Chicago boaters who got tired of hidden fees and confusing booking. So we built a better way: real-time availability, all-in packages with your captain already included, and a team that answers the phone.</p>
                </div>
                <div class="mt-8 grid gap-4 sm:grid-cols-2">
                    @foreach ($whyUs as $item)
                        <div class="reveal group rounded-3xl border border-navy-100 bg-white p-6 transition duration-300 hover:-translate-y-1 hover:border-brass-300 hover:shadow-card" data-delay="{{ $loop->iteration }}">
                            <span class="grid h-12 w-12 place-items-center rounded-2xl bg-brass-50 text-brass-600 transition duration-300 group-hover:bg-navy-950 group-hover:text-brass-300"><i data-lucide="{{ $item['icon'] }}" class="h-6 w-6"></i></span>
                            <h3 class="mt-4 text-lg font-bold text-navy-950">{{ $item['title'] }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-navy-500">{{ $item['text'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- ============================== HOW IT WORKS (scroll-driven cards, ui/motion.js) ============================== --}}
    <section class="relative overflow-hidden bg-gradient-to-b from-white to-shell py-12 md:py-14" data-steps>
        <div class="pointer-events-none absolute -right-32 top-10 h-80 w-80 rounded-full bg-brass-100/60 blur-3xl" aria-hidden="true"></div>
        <div class="container relative">
            <div class="flex flex-col justify-between gap-6 md:flex-row md:items-end">
                <x-section-heading eyebrow="How it works" class="reveal max-w-2xl" subtitle="From the first click to the dock — most guests are booked in under three minutes.">
                    Book your Chicago yacht in <em class="whitespace-nowrap">3 easy steps</em>
                </x-section-heading>
                <div class="reveal">
                    <x-button :href="route('yachts.index')" variant="dark" size="lg" icon="arrow-right">Start Booking</x-button>
                </div>
            </div>

            {{-- progress: fills as the section scrolls by --}}
            <div class="mt-8 h-1 w-full overflow-hidden rounded-full bg-navy-100" aria-hidden="true"><span class="steps-fill block h-full w-full rounded-full bg-gradient-to-r from-brass-300 to-brass-500"></span></div>

            <ol class="mt-6 grid gap-5 md:grid-cols-3 md:gap-6">
                @foreach ($steps as $step)
                    <li class="relative flex flex-col rounded-3xl bg-white p-6 shadow-xs ring-1 ring-navy-100 md:p-7" data-step>
                        <div class="flex items-center justify-between">
                            <span class="step-dot grid h-12 w-12 place-items-center rounded-2xl bg-navy-950 text-brass-300"><i data-lucide="{{ $step['icon'] }}" class="h-6 w-6"></i></span>
                            <span class="step-num font-display text-6xl leading-none" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span>
                        </div>
                        <p class="mt-5 text-[11px] font-bold uppercase tracking-[0.25em] text-brass-600">Step {{ $loop->iteration }}</p>
                        <h3 class="mt-1 text-xl font-bold text-navy-950">{{ $step['title'] }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-navy-500">{{ $step['text'] }}</p>

                        {{-- a glimpse of the step, drawn in HTML --}}
                        <div class="mt-auto pt-6" aria-hidden="true">
                            <div class="rounded-2xl bg-white p-4 shadow-xs ring-1 ring-navy-100">
                                @if ($loop->index === 0)
                                    <div class="flex items-center gap-2 rounded-xl bg-navy-50 px-3 py-2 text-xs font-semibold text-navy-700"><i data-lucide="search" class="h-3.5 w-3.5 text-brass-500"></i>Sunset Skyline Cruise</div>
                                    <div class="mt-2 flex flex-wrap gap-2 text-[11px] font-bold">
                                        <span class="rounded-full bg-navy-950 px-2.5 py-1 text-white">Sat, Jun 14</span>
                                        <span class="rounded-full bg-navy-950 px-2.5 py-1 text-white">8 guests</span>
                                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-700"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>3 yachts free</span>
                                    </div>
                                @elseif ($loop->index === 1)
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-navy-400">Departures · Sat, Jun 14</p>
                                    <div class="mt-2 grid grid-cols-4 gap-1.5 text-center text-[11px] font-bold">
                                        <span class="rounded-lg py-1.5 text-navy-700 ring-1 ring-navy-100">5:00</span>
                                        <span class="rounded-lg bg-brass-400 py-1.5 text-navy-950">5:30</span>
                                        <span class="rounded-lg py-1.5 text-navy-700 ring-1 ring-navy-100">6:00</span>
                                        <span class="rounded-lg py-1.5 text-navy-300 line-through ring-1 ring-navy-100">6:30</span>
                                    </div>
                                    <p class="mt-2 flex items-center justify-between text-xs font-semibold text-navy-600"><span>3 hours · captain included</span><i data-lucide="calendar-check" class="h-4 w-4 text-brass-500"></i></p>
                                @else
                                    <div class="flex items-center gap-3">
                                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brass-400 text-navy-950"><i data-lucide="check" class="h-5 w-5"></i></span>
                                        <div class="min-w-0">
                                            <p class="text-sm font-bold text-navy-950">Booked &amp; paid</p>
                                            <p class="font-mono text-[11px] font-bold tracking-widest text-navy-400">CYB-7K3P9Q</p>
                                        </div>
                                    </div>
                                    <p class="mt-3 flex items-center gap-1.5 text-xs font-semibold text-navy-600"><i data-lucide="map-pin" class="h-3.5 w-3.5 text-brass-500"></i>Your captain meets you at the dock</p>
                                @endif
                            </div>
                        </div>
                        @unless ($loop->last)
                            <span class="absolute -right-5 top-1/2 z-10 hidden h-10 w-10 -translate-y-1/2 place-items-center rounded-full bg-white text-brass-500 shadow-card ring-1 ring-navy-100 md:grid" aria-hidden="true"><i data-lucide="arrow-right" class="h-4 w-4"></i></span>
                        @endunless
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- ============================== TESTIMONIALS (auto-playing carousel; Admin → Website → Reviews, 10.C.2) ============================== --}}
    @if ($testimonials->isNotEmpty())
    <section class="py-12 md:py-14" data-carousel data-autoplay="2000" aria-roledescription="carousel" aria-label="Guest reviews">
        <div class="container">
            <div class="flex flex-col justify-between gap-6 md:flex-row md:items-end">
                <x-section-heading eyebrow="Guest Reviews" class="reveal max-w-2xl">
                    @if ($rating->count !== '')
                        Loved by <em>{{ $rating->count }}</em> happy crews
                    @else
                        Loved by <em>happy crews</em>
                    @endif
                </x-section-heading>
                <div class="reveal flex items-center gap-4">
                    <span data-counter class="font-display text-lg text-navy-400" aria-hidden="true">01 / {{ sprintf('%02d', $testimonials->count()) }}</span>
                    <button type="button" data-prev class="grid h-12 w-12 place-items-center rounded-full border border-navy-200 text-navy-900 transition hover:bg-navy-950 hover:text-white" aria-label="Previous review"><i data-lucide="arrow-left" class="h-5 w-5"></i></button>
                    <button type="button" data-next class="grid h-12 w-12 place-items-center rounded-full bg-navy-950 text-white transition hover:bg-brass-400 hover:text-navy-950" aria-label="Next review"><i data-lucide="arrow-right" class="h-5 w-5"></i></button>
                </div>
            </div>
        </div>
        <div class="container mt-8">
            <div data-track class="no-scrollbar -my-4 flex snap-x snap-mandatory gap-6 overflow-x-auto py-4" tabindex="0" aria-label="Reviews, scroll sideways">
                @foreach ($testimonials as $review)
                    @php
                        $initials = collect(explode(' ', $review->name))->map(fn ($part) => mb_substr($part, 0, 1))->implode('');
                    @endphp
                    <figure class="review-card flex w-[86%] shrink-0 snap-start flex-col rounded-3xl p-8 shadow-card ring-1 sm:w-[60%] lg:w-[calc((100%-3rem)/3)]" data-slide>
                        <div class="flex items-center justify-between">
                            <i data-lucide="quote" class="rc-quote h-8 w-8"></i>
                            <x-stars :rating="$review->rating" />
                        </div>
                        <blockquote class="rc-text mt-4 flex-1 leading-relaxed">"{{ $review->quote }}"</blockquote>
                        <figcaption class="rc-divider mt-6 flex items-center gap-4 border-t pt-5">
                            <span class="rc-avatar grid h-11 w-11 place-items-center rounded-full text-sm font-bold" aria-hidden="true">{{ $initials }}</span>
                            <div>
                                <p class="rc-name font-bold">{{ $review->name }}</p>
                                <p class="rc-trip text-xs">{{ $review->trip }}</p>
                            </div>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
            <div class="mt-6 h-1 w-full overflow-hidden rounded-full bg-navy-100" aria-hidden="true"><div data-progress class="h-full w-[12%] rounded-full bg-brass-400 transition-all duration-500"></div></div>
        </div>
    </section>
    @endif

    {{-- ============================== GALLERY ============================== --}}
    <section class="bg-white py-12 md:py-14">
        <div class="container">
            <div class="reveal flex flex-col justify-between gap-6 md:flex-row md:items-end">
                <x-section-heading eyebrow="Life on the lake" subtitle="Golden hours, skyline nights and good company — a few moments from Chicago's waterfront.">Moments from the water</x-section-heading>
                @if ($instagram = site('social')['instagram'])
                    <a href="{{ $instagram }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 text-sm font-bold text-navy-900 hover:text-brass-600"><i data-lucide="instagram" class="h-5 w-5"></i>{{ '@'.App\Support\SiteInfo::handle($instagram) }}</a>
                @endif
            </div>
            <div class="mt-8 grid auto-rows-[150px] grid-cols-2 gap-3 md:auto-rows-[190px] md:grid-cols-4 md:gap-4" data-lightbox-gallery>
                @foreach ($gallery as $photo)
                    <button type="button" data-lightbox="{{ asset($photo->image) }}" aria-label="Open photo: {{ $photo->alt }}"
                            @class([
                                'reveal group relative overflow-hidden rounded-3xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brass-400',
                                'col-span-2 row-span-2' => $loop->index === 0,
                                'row-span-2' => $loop->index === 2,
                            ])
                            @if ($loop->index % 4) data-delay="{{ $loop->index % 4 }}" @endif>
                        <img src="{{ asset($photo->image) }}" alt="{{ $photo->alt }}" loading="lazy" class="h-full w-full object-cover transition duration-700 group-hover:scale-110">
                        <span class="absolute inset-0 bg-gradient-to-t from-navy-950/70 via-transparent to-transparent opacity-0 transition duration-500 group-hover:opacity-100"></span>
                        @if ($photo->caption)
                            <span class="absolute bottom-4 left-4 translate-y-2 text-left font-display text-lg text-white opacity-0 transition duration-500 group-hover:translate-y-0 group-hover:opacity-100">{{ $photo->caption }}</span>
                        @endif
                        <span class="absolute right-4 top-4 grid h-9 w-9 scale-75 place-items-center rounded-full bg-white/90 text-navy-950 opacity-0 transition duration-500 group-hover:scale-100 group-hover:opacity-100" aria-hidden="true"><i data-lucide="expand" class="h-4 w-4"></i></span>
                    </button>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============================== FAQ (Admin → Website → FAQs, "home page", 10.C.2) ============================== --}}
    @if ($faqs->isNotEmpty())
    <section class="py-12 md:py-14">
        <div class="container grid gap-10 lg:grid-cols-[1fr_1.5fr]">
            <div class="reveal lg:sticky lg:top-28 lg:self-start">
                <x-section-heading eyebrow="FAQ" subtitle="Can't find what you're looking for? Our crew is on the phone every day.">
                    Questions before you set sail?
                </x-section-heading>
                <div class="relative mt-8 overflow-hidden rounded-3xl bg-navy-950 p-7 text-white">
                    <div class="pointer-events-none absolute -right-16 -top-16 h-48 w-48 rounded-full bg-brass-400/15 blur-2xl" aria-hidden="true"></div>
                    <p class="relative font-display text-2xl">Talk to a charter expert</p>
                    <p class="relative mt-2 text-sm text-white/60">{{ $business['hours'] }}</p>
                    <div class="relative mt-6 flex flex-col gap-3 sm:flex-row lg:flex-col xl:flex-row">
                        <a href="tel:{{ $business['phone_href'] }}" class="inline-flex items-center justify-center gap-2 rounded-full bg-brass-400 px-6 py-3 text-sm font-bold text-navy-950 transition hover:bg-brass-300"><i data-lucide="phone" class="h-4 w-4"></i>Call us</a>
                        <a href="{{ route('contact') }}" class="inline-flex items-center justify-center gap-2 rounded-full border border-white/20 px-6 py-3 text-sm font-bold transition hover:bg-white hover:text-navy-950"><i data-lucide="message-circle" class="h-4 w-4"></i>Send a message</a>
                    </div>
                </div>
            </div>
            <x-accordion class="reveal faq-cards">
                @foreach ($faqs as $faq)
                    <x-accordion.item :question="$faq->question" :open="$loop->first">{{ $faq->answer }}</x-accordion.item>
                @endforeach
            </x-accordion>
        </div>
    </section>
    @endif

    {{-- ============================== CTA (full-width parallax, ui/motion.js) ============================== --}}
    <section class="relative isolate overflow-hidden bg-navy-950 py-20 text-center text-white md:py-24">
        <img src="{{ asset('images/site/cta-skyline.webp') }}" alt="" loading="lazy" data-parallax="0.12" class="absolute inset-0 -z-20 h-full w-full scale-[1.15] object-cover">
        <div class="absolute inset-0 -z-10 bg-navy-950/35"></div>
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_center,rgb(7_17_30/0.55)_0%,rgb(7_17_30/0.15)_70%)]"></div>
        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy-950 from-5% via-navy-950/10 via-45% to-navy-950/45"></div>
        <div class="container reveal">
            <p class="inline-flex items-center gap-2 rounded-full border border-brass-300/40 bg-navy-950/50 px-4 py-1.5 text-xs font-bold uppercase tracking-[0.3em] text-brass-300 backdrop-blur">Summer dates are filling fast</p>
            <h2 class="mx-auto mt-5 max-w-3xl font-display text-4xl leading-tight [text-shadow:0_2px_24px_rgb(7_17_30/0.6)] md:text-6xl md:leading-none">Ready to see Chicago <em class="text-brass-300">from the water?</em></h2>
            <p class="mx-auto mt-5 max-w-xl text-white/85 [text-shadow:0_1px_12px_rgb(7_17_30/0.7)]">Pick your yacht, choose your experience and lock in your date in under three minutes.</p>
            <div class="mt-10 flex flex-col items-center justify-center gap-3 sm:flex-row">
                <a href="{{ route('yachts.index') }}" class="group inline-flex items-center gap-2 rounded-full bg-brass-400 px-8 py-4 text-sm font-bold text-navy-950 shadow-glow transition hover:-translate-y-0.5 hover:bg-brass-300">Book Now <i data-lucide="arrow-right" class="h-4 w-4 transition group-hover:translate-x-1"></i></a>
                <a href="tel:{{ $business['phone_href'] }}" class="inline-flex items-center gap-2 rounded-full border border-white/30 bg-navy-950/40 px-8 py-4 text-sm font-bold text-white backdrop-blur transition hover:bg-white hover:text-navy-950"><i data-lucide="phone" class="h-4 w-4"></i>{{ $business['phone'] }}</a>
            </div>
            <ul class="mt-10 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-xs font-semibold text-white/80">
                <li class="inline-flex items-center gap-1.5"><i data-lucide="ship-wheel" class="h-4 w-4 text-brass-300"></i>Captain included</li>
                <li class="inline-flex items-center gap-1.5"><i data-lucide="cloud-sun" class="h-4 w-4 text-brass-300"></i>Weather guarantee</li>
                <li class="inline-flex items-center gap-1.5"><i data-lucide="lock" class="h-4 w-4 text-brass-300"></i>Secure checkout</li>
            </ul>
        </div>
    </section>
@endsection
