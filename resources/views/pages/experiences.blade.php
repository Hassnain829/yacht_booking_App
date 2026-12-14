@extends('layouts.app', [
    'title' => 'Experiences & Events',
    'description' => 'Sunset skyline cruises, Playpen swim parties, Navy Pier fireworks, river architecture tours, proposals and corporate charters — ready-made yacht experiences in Chicago.',
    'page' => 'experiences',
])

@php
    $business = config('site.business');
    $chipOn = 'inline-flex shrink-0 items-center gap-2 rounded-full bg-navy-950 px-5 py-2.5 text-sm font-bold text-white';
    $chipOff = 'inline-flex shrink-0 items-center gap-2 rounded-full border border-navy-200 px-5 py-2.5 text-sm font-bold text-navy-700 hover:border-navy-950';
    $categories = App\Http\Controllers\ExperienceController::CATEGORIES;
    $counts = $experiences->countBy('category');
    $shown = $experiences->filter(fn ($experience) => $category === 'all' || $experience->category === $category)->values();
    $first = $shown->first();
    $label = 'text-[10px] font-bold uppercase tracking-[0.2em] text-navy-400';
    $price = fn ($experience) => $experience->from_cents !== null ? money($experience->from_cents, 'never') : 'On request';
    // How every experience works, said once above the list instead of in every chapter (10.A).
    $basics = [
        ['icon' => 'gift', 'title' => 'Free with your charter', 'text' => 'The experience is free: you pay only for the yacht and its captain, by the hour.'],
        ['icon' => 'clock', 'title' => 'Its own departure window', 'text' => 'Each one departs inside its own window on its days — the booking card shows only start times that fit.'],
        ['icon' => 'ship-wheel', 'title' => 'Your yacht, your hours', 'text' => 'Pick any yacht that offers it and how many hours. Extras are optional, added at checkout.'],
    ];
@endphp

@section('content')
    <x-page-hero image="images/site/experiences-hero.webp" crumb="Experiences" image-class="opacity-45" overlay-class="from-navy-950/85 via-navy-950/40 to-navy-950"
                 intro="Chicago's favourite ways to spend a few hours on the water — each with its own route and departure times, planned by our captains. Pick one, choose your yacht and how many hours, and we handle the rest.">
        Experiences <em>&amp; Events</em>
    </x-page-hero>

    {{-- Category filter: plain links (work without JS); resources/js/pages/experiences.js filters instantly. A category
         with nothing live (hidden or trashed in the admin) gets no chip. --}}
    <section class="sticky top-20 z-30 border-b border-navy-100 bg-white/90 backdrop-blur-lg">
        <div class="container">
            <nav id="exp-filter" class="no-scrollbar -mx-1 flex gap-2 overflow-x-auto px-1 py-4" aria-label="Experience category" data-chip-on="{{ $chipOn }}" data-chip-off="{{ $chipOff }}">
                @foreach ($categories as $value => $name)
                    @php
                        $count = $value === 'all' ? $experiences->count() : ($counts[$value] ?? 0);
                    @endphp
                    @continue($count === 0 && $value !== 'all' && $category !== $value)
                    <a href="{{ route('experiences.index', $value === 'all' ? [] : ['category' => $value]) }}" data-cat="{{ $value }}"
                       @if ($category === $value) aria-current="true" @endif class="{{ $category === $value ? $chipOn : $chipOff }}">{{ $name }}<span class="text-xs font-semibold opacity-50">{{ $count }}</span></a>
                @endforeach
            </nav>
        </div>
    </section>

    <section class="pb-6 pt-10 md:pt-12">
        <div class="container">
            <ul class="reveal grid gap-5 border-b border-navy-100 pb-10 md:grid-cols-3 md:gap-10">
                @foreach ($basics as $basic)
                    <li class="flex items-start gap-3.5">
                        <i data-lucide="{{ $basic['icon'] }}" class="mt-0.5 h-5 w-5 shrink-0 text-brass-500"></i>
                        <span><span class="block text-sm font-bold text-navy-950">{{ $basic['title'] }}</span><span class="mt-1 block text-sm leading-relaxed text-navy-500">{{ $basic['text'] }}</span></span>
                    </li>
                @endforeach
            </ul>

            {{-- Chapters (10.A): on lg+ the photo stays on the left (data-exp-stage) and changes to the experience being
                 read; on phones each chapter shows its own photo. --}}
            <div class="lg:grid lg:grid-cols-2 lg:gap-16">
                <div class="hidden lg:block">
                    <div data-exp-stage class="sticky top-44 mt-12 h-[calc(100dvh-14rem)] min-h-[26rem] overflow-hidden rounded-[2rem] bg-navy-950 shadow-2xl">
                        @foreach ($experiences as $experience)
                            <img data-stage-img data-for="{{ $experience->slug }}" src="{{ asset($experience->image) }}" alt="" @if ($experience !== $first) loading="lazy" @endif
                                 @class(['exp-stage-img absolute inset-0 h-full w-full object-cover', 'is-on' => $experience === $first])>
                        @endforeach
                        <div class="absolute inset-0 bg-gradient-to-t from-navy-950/90 via-navy-950/10 to-navy-950/20" aria-hidden="true"></div>
                        <div class="absolute inset-x-8 bottom-8 pr-10 text-white" aria-hidden="true">
                            <p class="font-display text-lg text-brass-300"><span data-stage-num>01</span> <span class="text-white/40">/ <span data-stage-total>{{ str_pad((string) $shown->count(), 2, '0', STR_PAD_LEFT) }}</span></span></p>
                            <p data-stage-name class="mt-2 font-display text-4xl leading-tight xl:text-5xl xl:leading-none">{{ $first?->name }}</p>
                            <p data-stage-meta class="mt-3 text-sm text-white/70">{{ $first ? ($categories[$first->category] ?? '').' · Trips from '.$price($first) : '' }}</p>
                        </div>
                        <nav class="absolute right-6 top-1/2 flex -translate-y-1/2 flex-col gap-2" aria-label="Jump to an experience">
                            @foreach ($experiences as $experience)
                                <a href="#{{ $experience->slug }}" data-stage-dot data-for="{{ $experience->slug }}" @unless ($category === 'all' || $experience->category === $category) hidden @endunless
                                   @class(['exp-dot', 'is-on' => $experience === $first])><span class="sr-only">{{ $experience->name }}</span></a>
                            @endforeach
                        </nav>
                    </div>
                </div>

                <div id="exp-list">
                    @foreach ($experiences as $experience)
                        @php
                            $visible = $category === 'all' || $experience->category === $category;
                            $number = str_pad((string) ($visible ? $shown->search($experience, true) + 1 : 0), 2, '0', STR_PAD_LEFT);
                            $more = $experience->boats->count() - 2;
                        @endphp
                        <article id="{{ $experience->slug }}" data-cat="{{ $experience->category }}" data-name="{{ $experience->name }}" data-meta="{{ ($categories[$experience->category] ?? '').' · Trips from '.$price($experience) }}"
                                 @class(['exp-chapter flex scroll-mt-44 flex-col justify-center border-b border-navy-100 py-12 lg:min-h-[80vh] lg:py-16', 'is-active' => $experience === $first]) @unless ($visible) hidden @endunless>
                            <div class="relative mb-7 aspect-[4/3] overflow-hidden rounded-[1.75rem] sm:aspect-[16/10] lg:hidden">
                                <img src="{{ asset($experience->image) }}" alt="{{ $experience->name }}" loading="lazy" class="h-full w-full object-cover">
                                <span class="absolute bottom-4 right-4 rounded-full bg-white px-4 py-2 text-sm font-extrabold text-navy-950 shadow-lg">{{ $experience->from_cents !== null ? 'From '.$price($experience) : 'On request' }}</span>
                            </div>

                            <div class="flex items-center gap-4">
                                <span data-num class="exp-num font-display text-5xl leading-none">{{ $number }}</span>
                                <span class="h-px flex-1 bg-navy-100" aria-hidden="true"></span>
                                <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-[0.2em] text-brass-700"><i data-lucide="{{ $experience->icon }}" class="h-4 w-4"></i>{{ $categories[$experience->category] ?? 'Experience' }}</span>
                            </div>
                            <h2 class="mt-6 font-display text-4xl leading-tight text-navy-950 md:text-5xl md:leading-none">{{ $experience->name }}</h2>
                            <p class="mt-3 font-display text-xl italic text-brass-600">{{ $experience->tagline }}</p>
                            <p class="mt-5 text-base leading-relaxed text-navy-600 sm:text-lg sm:leading-8">{{ $experience->description }}</p>

                            <dl class="mt-7 grid grid-cols-2 gap-x-6 gap-y-4 border-y border-navy-100 py-5 sm:grid-cols-4 lg:grid-cols-2 xl:grid-cols-4">
                                <div><dt class="{{ $label }}">Departs</dt><dd class="mt-1 text-sm font-bold text-navy-950">{{ $experience->departs_label ?: '—' }}</dd></div>
                                <div><dt class="{{ $label }}">Available</dt><dd class="mt-1 text-sm font-bold text-navy-950">{{ $experience->days_label }}</dd></div>
                                <div><dt class="{{ $label }}">Trip length</dt><dd class="mt-1 text-sm font-bold text-navy-950">Your choice</dd></div>
                                <div>
                                    <dt class="{{ $label }}">Trips from</dt>
                                    <dd class="mt-1 text-sm font-bold text-navy-950">{{ $price($experience) }}
                                        <span class="block text-[11px] font-medium text-navy-400">{{ $experience->from_cents !== null ? 'incl. captain · before tax' : 'no yacht offers it right now' }}</span></dd>
                                </div>
                            </dl>

                            @if (! empty($experience->includes))
                                <ul class="mt-6 grid gap-x-6 gap-y-2.5 sm:grid-cols-2" aria-label="Included">
                                    @foreach ($experience->includes as $item)
                                        <li class="flex items-center gap-2.5 text-sm font-semibold text-navy-700"><i data-lucide="check" class="h-4 w-4 shrink-0 text-brass-500"></i>{{ $item }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($experience->extras_label)
                                <p class="mt-5 flex items-start gap-2.5 text-sm text-navy-600"><i data-lucide="gift" class="mt-0.5 h-4 w-4 shrink-0 text-brass-500"></i><span>Optional extras at checkout: <strong class="text-navy-900">{{ $experience->extras_label }}</strong>.</span></p>
                            @endif

                            <div class="mt-8 flex flex-wrap items-center justify-between gap-x-6 gap-y-5">
                                @if ($experience->boats->isNotEmpty())
                                    {{-- Each photo opens that yacht's booking card with this experience picked. --}}
                                    <div class="flex min-w-0 items-center gap-3">
                                        <div class="flex shrink-0 -space-x-2.5">
                                            @foreach ($experience->boats->take(4) as $boat)
                                                <a href="{{ route('yachts.show', [$boat->slug, 'experience' => $experience->slug]) }}{{ $boat->booking_enabled ? '#book' : '' }}" title="{{ $boat->title }}{{ $boat->booking_enabled ? '' : ' (unavailable)' }}"
                                                   class="relative block h-10 w-10 overflow-hidden rounded-full ring-2 ring-shell transition hover:z-10 hover:-translate-y-0.5 hover:ring-brass-400">
                                                    <img src="{{ asset($boat->cover_card ?? $boat->cover) }}" alt="" loading="lazy" @class(['h-full w-full object-cover', 'grayscale' => ! $boat->booking_enabled])>
                                                    <span class="sr-only">{{ $boat->title }}</span>
                                                </a>
                                            @endforeach
                                        </div>
                                        <div class="min-w-0">
                                            <p class="{{ $label }}">{{ trans_choice('{1} 1 yacht offers it|[2,*] :count yachts offer it', $experience->boats->count()) }}</p>
                                            <p class="truncate text-sm font-semibold text-navy-800">{{ $experience->boats->take(2)->pluck('title')->join(', ') }}@if ($more > 0) <span class="text-navy-400">+{{ $more }} more</span>@endif</p>
                                        </div>
                                    </div>
                                @endif
                                <div class="flex flex-wrap gap-3">
                                    <x-button :href="$experience->book_url" icon="arrow-right">Book this experience</x-button>
                                    <x-button :href="route('yachts.index', ['experience' => $experience->slug])" variant="outline">See yachts</x-button>
                                </div>
                            </div>
                        </article>
                    @endforeach
                    <div id="exp-empty" @class(['py-16 text-center', 'hidden' => $shown->isNotEmpty()])>
                        <i data-lucide="sailboat" class="mx-auto h-10 w-10 text-navy-300"></i>
                        <p class="mt-4 font-display text-2xl text-navy-950">Nothing here right now</p>
                        <p class="mt-2 text-sm text-navy-500">Try another category — or <a href="{{ route('contact') }}" class="font-bold text-brass-600 hover:text-brass-700">tell us what you have in mind</a>.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Custom events: the home page's full-width parallax (ui/motion.js), fading into the footer. --}}
    <section class="relative isolate overflow-hidden bg-navy-950 py-20 text-center text-white md:py-24">
        <img src="{{ asset('images/site/events-skyline.webp') }}" alt="" loading="lazy" data-parallax="0.12" class="absolute inset-0 -z-20 h-full w-full scale-[1.15] object-cover">
        <div class="absolute inset-0 -z-10 bg-navy-950/25"></div>
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_center,rgb(7_17_30/0.55)_0%,rgb(7_17_30/0.15)_70%)]"></div>
        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy-950 from-5% via-navy-950/10 via-45% to-navy-950/45"></div>
        <div class="container reveal">
            <p class="inline-flex items-center gap-2 rounded-full border border-brass-300/40 bg-navy-950/50 px-4 py-1.5 text-xs font-bold uppercase tracking-[0.3em] text-brass-300 backdrop-blur">Custom events</p>
            <h2 class="mx-auto mt-5 max-w-3xl font-display text-4xl leading-tight [text-shadow:0_2px_24px_rgb(7_17_30/0.6)] md:text-6xl md:leading-none">Planning something <em class="text-brass-300">bigger?</em></h2>
            <p class="mx-auto mt-5 max-w-xl text-white/85 [text-shadow:0_1px_12px_rgb(7_17_30/0.7)]">Weddings, product launches, multi-yacht flotillas and brand activations — our events team builds a custom plan and quote within 24 hours.</p>
            <div class="mt-10 flex flex-col items-center justify-center gap-3 sm:flex-row">
                <a href="{{ route('contact') }}" class="group inline-flex items-center gap-2 rounded-full bg-brass-400 px-8 py-4 text-sm font-bold text-navy-950 shadow-glow transition hover:-translate-y-0.5 hover:bg-brass-300">Request a custom quote <i data-lucide="arrow-right" class="h-4 w-4 transition group-hover:translate-x-1"></i></a>
                <a href="tel:{{ $business['phone_href'] }}" class="inline-flex items-center gap-2 rounded-full border border-white/30 bg-navy-950/40 px-8 py-4 text-sm font-bold text-white backdrop-blur transition hover:bg-white hover:text-navy-950"><i data-lucide="phone" class="h-4 w-4"></i>{{ $business['phone'] }}</a>
            </div>
            <ul class="mt-10 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-xs font-semibold text-white/80">
                <li class="inline-flex items-center gap-1.5"><i data-lucide="badge-check" class="h-4 w-4 text-brass-300"></i>Dedicated event coordinator</li>
                <li class="inline-flex items-center gap-1.5"><i data-lucide="utensils" class="h-4 w-4 text-brass-300"></i>Catering, bar &amp; entertainment</li>
                <li class="inline-flex items-center gap-1.5"><i data-lucide="users" class="h-4 w-4 text-brass-300"></i>Groups up to 250 across yachts</li>
            </ul>
        </div>
    </section>
@endsection
