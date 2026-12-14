@extends('layouts.app', [
    'title' => 'About Us',
    'description' => 'Chicago Yacht Booking began with one sailboat at Belmont Harbor. Meet our USCG-licensed captains and the Chicago harbors we sail from.',
    'page' => 'about',
])

@php
    $business = config('site.business');
    // Copy is fixed here until the CMS (10.C); the captains and the harbors come from the admin.
    $promises = [
        ['shield-check', 'Safety first, always', 'USCG-licensed captains, fully insured yachts, inspected safety gear and conservative weather calls. No exceptions.'],
        ['compass', 'Local expertise', 'Our captains know every corner of the lakefront — where to anchor, when the light is perfect and how to skip the crowds.'],
        ['heart-handshake', 'Real hospitality', 'From the first call to the last line tied, we treat every booking like a celebration — because it usually is.'],
    ];
    $harborCount = $harbors->count();
    $harborWord = ['One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve'][$harborCount - 1] ?? (string) $harborCount;
    $harborHeading = $harborCount === 1 ? 'Our Chicago harbor' : $harborWord.' Chicago harbors';
    // A harbor without its own photo shows a Chicago lakefront photo, never the placeholder boat drawing.
    $harborImage = fn ($harbor) => $harbor->image === App\Services\PublicCatalog::PLACEHOLDER ? 'images/site/harbor-skyline.webp' : $harbor->image;
    $firstHarbor = $harbors->first();
@endphp

@section('content')
    <x-page-hero image="images/site/skyline-dylan.webp" crumb="About Us" image-class="opacity-50" overlay-class="from-navy-950/85 via-navy-950/35 to-navy-950"
                 intro="We started with one boat and a simple idea: booking a yacht in Chicago should be as easy and honest as booking a table.">
        Chicago boaters, <em>at your service</em>
    </x-page-hero>

    {{-- Story --}}
    <section class="py-12 md:py-16">
        <div class="container grid items-center gap-12 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:gap-20">
            <div class="reveal relative mx-auto w-full max-w-lg lg:max-w-none">
                <img src="{{ asset('images/site/about-captain.webp') }}" alt="A captain at the wheel of a boat" loading="lazy" class="aspect-[4/5] w-full rounded-[2rem] object-cover shadow-2xl">
                {{-- Offsets stay inside the container padding (no page overflow on phones / tablets). --}}
                <div class="absolute -right-3 -bottom-6 w-40 overflow-hidden rounded-3xl border-8 border-shell shadow-card sm:-right-6 sm:w-52 lg:-right-10 lg:w-60">
                    <img src="{{ asset('images/site/yacht-golden.webp') }}" alt="A sailboat on calm water at sunset" loading="lazy" class="aspect-square w-full object-cover">
                </div>
                <div class="absolute -left-3 top-8 rounded-2xl bg-brass-400 px-5 py-4 text-navy-950 shadow-glow sm:-left-6">
                    <p class="font-display text-4xl leading-none">2016</p>
                    <p class="mt-1 text-[10px] font-bold uppercase tracking-[0.2em]">On the water since</p>
                </div>
            </div>
            <div>
                <x-section-heading eyebrow="Our story" class="reveal">
                    From one sailboat to <em>Chicago's favorite</em> charter fleet
                </x-section-heading>
                <div class="reveal mt-6 space-y-4 text-base leading-relaxed text-navy-600 sm:text-lg sm:leading-8" data-delay="1">
                    <p>Chicago Yacht Booking began with a single sailboat at Belmont Harbor and a captain who loved showing friends the skyline from the lake. Word spread, the calendar filled, and we realized something: people wanted the experience, but hated the hassle.</p>
                    <p>So we built the company we'd want to book with. Live availability. Clear, all-in pricing with the captain already included. A team that picks up the phone. Today we run a hand-picked fleet from {{ $harborCount === 1 ? 'our Chicago harbor' : Str::lower($harborWord).' Chicago harbors' }} — and every charter still gets the same care as that very first sail.</p>
                </div>
                <dl class="reveal mt-10 grid grid-cols-2 gap-x-6 gap-y-6 border-t border-navy-100 pt-8 sm:grid-cols-4" data-delay="2">
                    <div><dt class="text-[10px] font-bold uppercase tracking-[0.2em] text-navy-400">Guests</dt><dd class="mt-1 font-display text-4xl text-navy-950"><span data-count="25" data-suffix="K+">25K+</span></dd></div>
                    <div><dt class="text-[10px] font-bold uppercase tracking-[0.2em] text-navy-400">Avg. rating</dt><dd class="mt-1 font-display text-4xl text-navy-950"><span data-count="{{ $rating->value }}" data-decimals="1">{{ number_format($rating->value, 1) }}</span></dd></div>
                    @if ($harborCount > 0)
                        <div><dt class="text-[10px] font-bold uppercase tracking-[0.2em] text-navy-400">{{ Str::plural('Harbor', $harborCount) }}</dt><dd class="mt-1 font-display text-4xl text-navy-950"><span data-count="{{ $harborCount }}">{{ $harborCount }}</span></dd></div>
                    @endif
                    <div><dt class="text-[10px] font-bold uppercase tracking-[0.2em] text-navy-400">Hidden fees</dt><dd class="mt-1 font-display text-4xl text-navy-950">0</dd></div>
                </dl>
            </div>
        </div>
    </section>

    {{-- Promises: editorial columns on navy (no boxes) --}}
    <section class="relative overflow-hidden bg-navy-950 py-14 text-white md:py-20">
        <div class="pointer-events-none absolute -right-40 -top-40 h-96 w-96 rounded-full bg-brass-400/10 blur-3xl" aria-hidden="true"></div>
        <div class="container relative">
            <div class="reveal flex flex-col justify-between gap-4 md:flex-row md:items-end">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.3em] text-brass-300">What we stand for</p>
                    <h2 class="mt-4 font-display text-4xl leading-tight md:text-5xl md:leading-none">Three promises on <em class="text-brass-300">every charter</em></h2>
                </div>
                <p class="max-w-sm text-sm leading-relaxed text-white/60">The same standard on every boat we list — whether it is a six-guest sailboat or the superyacht.</p>
            </div>
            <ol class="mt-12 grid gap-10 md:-mx-8 md:grid-cols-3 md:gap-0 md:divide-x md:divide-white/10">
                @foreach ($promises as [$icon, $title, $text])
                    <li class="reveal md:px-8" @if ($loop->index) data-delay="{{ $loop->index }}" @endif>
                        <div class="flex items-center gap-4">
                            <span class="promise-num font-display text-5xl leading-none">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="grid h-11 w-11 place-items-center rounded-full bg-brass-400/15 text-brass-300 ring-1 ring-brass-300/30"><i data-lucide="{{ $icon }}" class="h-5 w-5"></i></span>
                        </div>
                        <h3 class="mt-6 font-display text-2xl">{{ $title }}</h3>
                        <p class="mt-3 text-sm leading-relaxed text-white/60">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Crew: the captains the admin shows on the site (Admin → Captains → "Show on the site"; up to 8, admin order).
         Any count centres; a captain without a photo gets a navy portrait with their initials. --}}
    @if ($team->isNotEmpty())
        <section class="py-12 md:py-16">
            <div class="container">
                <div class="reveal flex flex-col justify-between gap-6 md:flex-row md:items-end">
                    <x-section-heading eyebrow="Meet the crew" class="max-w-2xl">Captains who love this lake</x-section-heading>
                    <ul class="flex flex-wrap gap-x-5 gap-y-2 text-xs font-semibold text-navy-600 md:max-w-sm md:justify-end">
                        <li class="inline-flex items-center gap-1.5"><i data-lucide="badge-check" class="h-4 w-4 text-brass-500"></i>USCG licensed</li>
                        <li class="inline-flex items-center gap-1.5"><i data-lucide="heart-pulse" class="h-4 w-4 text-brass-500"></i>CPR certified</li>
                        <li class="inline-flex items-center gap-1.5"><i data-lucide="shield-check" class="h-4 w-4 text-brass-500"></i>Background checked</li>
                    </ul>
                </div>
                <div class="mt-10 flex flex-wrap justify-center gap-x-4 gap-y-8 sm:gap-x-6 sm:gap-y-10">
                    @foreach ($team as $member)
                        <article class="reveal group w-[calc(50%-0.5rem)] sm:w-[calc(50%-0.75rem)] lg:w-[calc(25%-1.125rem)]" @if ($loop->index % 4) data-delay="{{ $loop->index % 4 }}" @endif>
                            <div class="relative aspect-[4/5] overflow-hidden rounded-[1.75rem] bg-navy-950">
                                @if ($member->photo)
                                    <img src="{{ asset($member->photo) }}" alt="{{ $member->name }}" loading="lazy" class="h-full w-full object-cover transition duration-700 group-hover:scale-105">
                                @else
                                    <div class="crew-blank grid h-full w-full place-items-center">
                                        <i data-lucide="anchor" class="absolute h-24 w-24 text-white/[0.04] sm:h-40 sm:w-40" aria-hidden="true"></i>
                                        <span class="crew-initials relative font-display text-5xl sm:text-7xl" aria-hidden="true">{{ $member->initials }}</span>
                                    </div>
                                @endif
                                <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-navy-950/85 to-transparent p-3 pt-12 sm:p-5 sm:pt-16">
                                    <p class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1.5 text-[11px] font-bold text-white backdrop-blur"><i data-lucide="ship-wheel" class="h-3.5 w-3.5 text-brass-300"></i>{{ $member->role }}</p>
                                </div>
                            </div>
                            <h3 class="mt-4 font-display text-xl text-navy-950 sm:mt-5 sm:text-2xl">{{ $member->name }}</h3>
                            @if ($member->bio)
                                <p class="mt-2 text-sm leading-relaxed text-navy-500">{{ $member->bio }}</p>
                            @endif
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- Harbors (from the admin: only harbors with a boat on the site). lg+: hovering a harbor shows its photo
         (ui/motion.js [data-occasion-preview] — it must wrap both the photo and the rows); phones: a small photo
         on each row. --}}
    @if ($harborCount > 0)
        <section class="border-t border-navy-100 bg-white py-12 md:py-16">
            <div class="container grid gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:gap-16" data-occasion-preview>
                <div class="hidden lg:block">
                    <div class="sticky top-28 overflow-hidden rounded-[2rem] bg-navy-950 shadow-2xl">
                        <div class="relative aspect-[4/5]">
                            <img data-preview-img src="{{ asset($harborImage($firstHarbor)) }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition-opacity duration-700">
                            <img data-preview-img alt="" class="absolute inset-0 h-full w-full object-cover opacity-0 transition-opacity duration-700">
                            <div class="absolute inset-0 bg-gradient-to-t from-navy-950/80 via-transparent to-transparent" aria-hidden="true"></div>
                            <p class="absolute bottom-6 left-7 inline-flex items-center gap-2 font-display text-2xl text-white"><i data-lucide="map-pin" class="h-5 w-5 text-brass-300"></i><span data-preview-caption>{{ $firstHarbor->name }}</span></p>
                        </div>
                    </div>
                </div>
                <div>
                    <x-section-heading eyebrow="Where we sail from" :tight="false" class="reveal">{{ $harborHeading }}</x-section-heading>
                    <p class="reveal mt-4 max-w-xl text-navy-600" data-delay="1">Board where it suits you — every yacht's page tells you exactly where your captain will meet you.</p>
                    <ol class="mt-8 divide-y divide-navy-100 border-y border-navy-100">
                        @foreach ($harbors as $harbor)
                            <li class="reveal">
                                <a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($harbor->map_query) }}" target="_blank" rel="noopener noreferrer"
                                   data-preview-src="{{ asset($harborImage($harbor)) }}" data-preview-caption="{{ $harbor->name }}"
                                   class="group -mx-4 flex items-center gap-4 rounded-2xl px-4 py-5 transition hover:bg-shell md:gap-6">
                                    <img src="{{ asset($harborImage($harbor)) }}" alt="" loading="lazy" class="h-16 w-20 shrink-0 rounded-xl object-cover lg:hidden">
                                    <span class="hidden w-10 shrink-0 font-display text-2xl text-navy-200 transition group-hover:text-brass-500 lg:block">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                    <span class="min-w-0 flex-1">
                                        @if ($harbor->area)
                                            <span class="block text-[10px] font-bold uppercase tracking-[0.2em] text-brass-600">{{ $harbor->area }}</span>
                                        @endif
                                        <span class="mt-0.5 block font-display text-2xl text-navy-950">{{ $harbor->name }}</span>
                                        @if ($harbor->notes)
                                            <span class="mt-1 block text-sm text-navy-500">{{ $harbor->notes }}</span>
                                        @endif
                                    </span>
                                    <span class="inline-flex shrink-0 items-center gap-1.5 text-sm font-bold text-navy-900 transition group-hover:text-brass-600"><i data-lucide="navigation" class="h-4 w-4"></i><span class="hidden sm:inline">Directions</span><span class="sr-only"> to {{ $harbor->name }} (opens Google Maps)</span></span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>
        </section>
    @endif

    {{-- CTA: the home page's full-width parallax (ui/motion.js), fading into the footer. --}}
    <section class="relative isolate overflow-hidden bg-navy-950 py-20 text-center text-white md:py-24">
        <img src="{{ asset('images/site/about-night-skyline.webp') }}" alt="" loading="lazy" data-parallax="0.12" class="absolute inset-0 -z-20 h-full w-full scale-[1.15] object-cover">
        <div class="absolute inset-0 -z-10 bg-navy-950/25"></div>
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_center,rgb(7_17_30/0.55)_0%,rgb(7_17_30/0.15)_70%)]"></div>
        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy-950 from-5% via-navy-950/10 via-45% to-navy-950/45"></div>
        <div class="container reveal">
            <p class="inline-flex items-center gap-2 rounded-full border border-brass-300/40 bg-navy-950/50 px-4 py-1.5 text-xs font-bold uppercase tracking-[0.3em] text-brass-300 backdrop-blur">Your captain is ready</p>
            <h2 class="mx-auto mt-5 max-w-3xl font-display text-4xl leading-tight [text-shadow:0_2px_24px_rgb(7_17_30/0.6)] md:text-6xl md:leading-none">Come sail <em class="text-brass-300">with us</em></h2>
            <p class="mx-auto mt-5 max-w-xl text-white/85 [text-shadow:0_1px_12px_rgb(7_17_30/0.7)]">Choose your yacht and experience in minutes — or tell us what you have in mind and we'll plan it with you.</p>
            <div class="mt-10 flex flex-col items-center justify-center gap-3 sm:flex-row">
                <a href="{{ route('yachts.index') }}" class="group inline-flex items-center gap-2 rounded-full bg-brass-400 px-8 py-4 text-sm font-bold text-navy-950 shadow-glow transition hover:-translate-y-0.5 hover:bg-brass-300">Book Now <i data-lucide="arrow-right" class="h-4 w-4 transition group-hover:translate-x-1"></i></a>
                <a href="{{ route('contact') }}" class="inline-flex items-center gap-2 rounded-full border border-white/30 bg-navy-950/40 px-8 py-4 text-sm font-bold text-white backdrop-blur transition hover:bg-white hover:text-navy-950"><i data-lucide="mail" class="h-4 w-4"></i>Contact Us</a>
            </div>
            <ul class="mt-10 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-xs font-semibold text-white/80">
                <li class="inline-flex items-center gap-1.5"><i data-lucide="ship-wheel" class="h-4 w-4 text-brass-300"></i>Captain included</li>
                <li class="inline-flex items-center gap-1.5"><i data-lucide="cloud-sun" class="h-4 w-4 text-brass-300"></i>Weather guarantee</li>
                <li class="inline-flex items-center gap-1.5"><i data-lucide="phone" class="h-4 w-4 text-brass-300"></i>{{ $business['phone'] }}</li>
            </ul>
        </div>
    </section>
@endsection
