@extends('layouts.app', [
    'seo' => 'contact', // title + description: Admin → Website → Search & sharing (10.D)
    'page' => 'contact',
])

@php
    $business = site();
    $copy = app(App\Services\SiteContentService::class)->get('contact'); // Admin → Website → Pages (10.C.4)
    $guestOptions = App\Services\ContactService::GUEST_RANGES;
    // "Open now" from the opening and closing times in Settings → Business details (Chicago time).
    $clock = now(config('app.display_timezone'))->format('H:i');
    $isOpen = $clock >= $business['opens'] && $clock < $business['closes'];
    $opensAt = Carbon\CarbonImmutable::createFromFormat('H:i', $business['opens'])->format(str_ends_with($business['opens'], ':00') ? 'g A' : 'g:i A');
    $ways = [
        ['icon' => 'phone', 'label' => 'Call or text', 'value' => $business['phone'], 'href' => 'tel:'.$business['phone_href'], 'note' => 'The fastest way to a charter expert'],
        ['icon' => 'mail', 'label' => 'Email', 'value' => $business['email'], 'href' => 'mailto:'.$business['email'], 'note' => 'For quotes, invoices and anything in writing'],
        ['icon' => 'clock', 'label' => 'Hours', 'value' => $business['hours'], 'href' => null, 'note' => 'Chicago time'],
        ['icon' => 'map-pin', 'label' => 'Main office', 'value' => $business['office'], 'href' => 'https://www.google.com/maps/search/?api=1&query='.urlencode($business['office']), 'note' => 'Visits by appointment'],
    ];
    $ways = array_values(array_filter($ways, fn (array $way) => $way['value'] !== '')); // a detail left empty in Settings isn't shown
    $pill = 'cursor-pointer rounded-full border border-navy-200 bg-white px-4 py-2 text-sm font-semibold text-navy-700 transition hover:border-navy-950 has-[:checked]:border-navy-950 has-[:checked]:bg-navy-950 has-[:checked]:text-white has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-brass-200';
    $legend = 'text-sm font-bold text-navy-800';
@endphp

{{-- For search engines (10.D): the business (how to reach us) and the quick answers. --}}
@push('head')
    <x-json-ld :data="app(App\Support\StructuredData::class)->contact($quickAnswers)" />
@endpush

@section('content')
    <x-page-hero image="images/site/contact-hero.webp" crumb="Contact Us" image-class="opacity-50" overlay-class="from-navy-950/85 via-navy-950/40 to-navy-950"
                 :intro="$copy['hero_text']">
        {{ App\Services\SiteContentService::accent($copy['hero_title']) }}
    </x-page-hero>

    <section class="py-12 md:py-16">
        {{-- Three blocks: ways to reach us, the form, the office map. Phones: in that order (the form before the map);
             lg+: the form on the right spanning both rows, the map under the ways on the left. --}}
        <div class="container grid gap-12 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)] lg:gap-x-16 lg:gap-y-8">
            <div class="lg:col-start-1 lg:row-start-1">
                <p @class(['reveal inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-xs font-bold', 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200' => $isOpen, 'bg-navy-50 text-navy-700 ring-1 ring-navy-100' => ! $isOpen])>
                    <span @class(['h-2 w-2 rounded-full', 'animate-pulse bg-emerald-500' => $isOpen, 'bg-navy-300' => ! $isOpen]) aria-hidden="true"></span>
                    {{ $isOpen ? 'Open now · we reply within the hour' : 'Closed now · we reply from '.$opensAt.' Chicago time' }}
                </p>
                <x-section-heading eyebrow="Talk to us" class="reveal mt-6">A real crew, <em>not a call centre</em></x-section-heading>
                <p class="reveal mt-4 max-w-md text-navy-600" data-delay="1">The people who answer know the boats, the harbors and the lake. Tell us the occasion — we'll match the yacht, the route and the time.</p>

                <ul class="reveal mt-8 divide-y divide-navy-100 border-y border-navy-100" data-delay="1">
                    @foreach ($ways as $way)
                        <li>
                            @php
                                $tag = $way['href'] ? 'a' : 'div';
                            @endphp
                            <{{ $tag }} @if ($way['href']) href="{{ $way['href'] }}" @if (str_starts_with($way['href'], 'https://')) target="_blank" rel="noopener noreferrer" @endif @endif class="group -mx-3 flex items-center gap-4 rounded-2xl px-3 py-4 transition {{ $way['href'] ? 'hover:bg-white' : '' }}">
                                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-navy-950 text-brass-300 transition group-hover:bg-brass-400 group-hover:text-navy-950"><i data-lucide="{{ $way['icon'] }}" class="h-4 w-4"></i></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-[10px] font-bold uppercase tracking-[0.2em] text-navy-400">{{ $way['label'] }}</span>
                                    <span class="mt-0.5 block break-words font-bold text-navy-950">{{ $way['value'] }}</span>
                                    <span class="block text-xs text-navy-500">{{ $way['note'] }}</span>
                                </span>
                                @if ($way['href'])
                                    <i data-lucide="arrow-up-right" class="h-4 w-4 shrink-0 text-navy-300 transition group-hover:text-brass-500"></i>
                                @endif
                            </{{ $tag }}>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- The form --}}
            <div class="reveal relative lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:self-start" data-delay="1">
                <div class="rounded-[2rem] bg-white p-6 shadow-2xl ring-1 ring-navy-100 sm:p-8 md:p-10">
                    <div id="contact-success" class="hidden py-16 text-center" tabindex="-1">
                        <span class="mx-auto grid h-20 w-20 place-items-center rounded-full bg-brass-100 text-brass-700"><i data-lucide="circle-check" class="h-10 w-10"></i></span>
                        <h2 class="mt-6 font-display text-4xl text-navy-950">Message received!</h2>
                        <p class="mx-auto mt-3 max-w-md text-navy-500">Thanks <span id="cs-name"></span> — a charter expert will reply within the hour. Want to lock in a date right now?</p>
                        <div class="mt-8 flex flex-wrap justify-center gap-3">
                            <x-button :href="route('yachts.index')" icon="arrow-right">Book online</x-button>
                            <x-button variant="outline" id="cs-again">Send another</x-button>
                        </div>
                    </div>

                    {{-- 9.1: POST /contact → ContactRequest (validation, honeypot, Turnstile when on, throttle) → ContactService
                         (stored, the business emailed, an auto-reply). resources/js/pages/contact.js sends it. The date is the
                         site's calendar (ui/date-picker.js); group size and experience are radio pills (one value each). --}}
                    <form id="contact-form" action="{{ route('contact.store') }}" method="post" novalidate>
                        @csrf
                        <p class="text-[11px] font-bold uppercase tracking-[0.25em] text-brass-600">Plan with us</p>
                        <h2 class="mt-2 font-display text-3xl text-navy-950 md:text-4xl">Send us a message</h2>
                        <p class="mt-2 text-sm text-navy-500">Fields marked * are required. The more you tell us, the better our first answer.</p>

                        <div class="mt-8 grid gap-5 sm:grid-cols-2">
                            <x-form.input name="name" label="Full name" required maxlength="100" autocomplete="name" placeholder="Jane Smith" icon="user" />
                            <x-form.input name="email" type="email" label="Email" required maxlength="254" autocomplete="email" placeholder="jane@email.com" icon="mail" />
                            <x-form.input name="phone" type="tel" label="Phone" maxlength="30" autocomplete="tel" placeholder="(312) 000-0000" icon="phone" />
                            <div>
                                <label for="f-date" class="text-sm font-bold text-navy-800">Preferred date</label>
                                <div class="mt-2 flex items-center gap-3 rounded-xl border border-navy-200 bg-white px-4 py-3.5 transition hover:border-navy-400 focus-within:border-navy-950 focus-within:ring-4 focus-within:ring-navy-100" data-field>
                                    <i data-lucide="calendar-days" class="h-4 w-4 shrink-0 text-navy-400"></i>
                                    <input id="f-date" type="date" name="date" min="{{ $today }}" data-date-picker data-placeholder="Not decided yet" class="w-full min-w-0 bg-transparent text-sm text-navy-950 focus:outline-hidden">
                                </div>
                            </div>
                        </div>

                        <fieldset class="mt-6">
                            <legend class="{{ $legend }}">Group size</legend>
                            <div class="mt-2.5 flex flex-wrap gap-2">
                                @foreach ($guestOptions as $value => $text)
                                    <label class="{{ $pill }}"><input type="radio" name="guests" value="{{ $value }}" class="sr-only">{{ $text }}</label>
                                @endforeach
                            </div>
                        </fieldset>

                        @if ($experiences->isNotEmpty())
                            <fieldset class="mt-6">
                                <legend class="{{ $legend }}">Interested in</legend>
                                <div class="mt-2.5 flex flex-wrap gap-2">
                                    <label class="{{ $pill }}"><input type="radio" name="experience" value="" checked class="sr-only">Not sure yet</label>
                                    @foreach ($experiences as $experience)
                                        <label class="{{ $pill }}"><input type="radio" name="experience" value="{{ $experience->slug }}" class="sr-only">{{ $experience->name }}</label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endif

                        <x-form.textarea name="message" label="Message" required maxlength="2000" rows="5" class="mt-6" placeholder="Tell us about your occasion, ideal timing and anything special…" />

                        {{-- Honeypot: humans never see or fill this field. --}}
                        <div class="hidden" aria-hidden="true"><label for="f-website">Website</label><input id="f-website" type="text" name="website" tabindex="-1" autocomplete="off"></div>
                        <x-turnstile class="mt-6" />

                        <div class="mt-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <x-button type="submit" variant="dark" size="xl" icon="send" class="w-full sm:w-auto"><span class="btn-label">Send message</span></x-button>
                            <p class="inline-flex items-center gap-2 text-xs text-navy-500"><i data-lucide="lock" class="h-3.5 w-3.5 text-brass-500"></i>We only use your details to answer you.</p>
                        </div>
                    </form>
                </div>
            </div>

            {{-- The office (Settings → Business details), not a harbor from the admin: the map always matches "Main office". --}}
            @if ($business['office'] !== '')
                <div class="reveal overflow-hidden rounded-[1.75rem] ring-1 ring-navy-100 lg:col-start-1 lg:row-start-2 lg:self-start">
                    <iframe title="Map of our main office, {{ $business['office'] }}" src="https://www.google.com/maps?q={{ urlencode($business['office']) }}&amp;output=embed" class="h-64 w-full border-0 grayscale-[30%]" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                </div>
            @endif
        </div>
    </section>

    {{-- Quick answers --}}
    @if ($quickAnswers->isNotEmpty())
        <section class="border-t border-navy-100 bg-white py-12 md:py-16">
            <div class="container grid gap-10 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)] lg:gap-16">
                <div>
                    <x-section-heading eyebrow="Before you write" class="reveal">Quick answers</x-section-heading>
                    <p class="reveal mt-4 max-w-md text-navy-600" data-delay="1">The questions we hear most. Anything else — call, email or send the form above.</p>
                </div>
                <x-accordion class="reveal faq-cards">
                    @foreach ($quickAnswers as $qa)
                        <x-accordion.item :question="$qa->question" :open="$loop->first">{{ $qa->answer }}</x-accordion.item>
                    @endforeach
                </x-accordion>
            </div>
        </section>
    @endif

    {{-- CTA: the home page's full-width parallax (ui/motion.js), fading into the footer. --}}
    <section class="relative isolate overflow-hidden bg-navy-950 py-20 text-center text-white md:py-24">
        <img src="{{ asset('images/site/contact-lakefront.webp') }}" alt="" loading="lazy" data-parallax="0.12" class="absolute inset-0 -z-20 h-full w-full scale-[1.15] object-cover">
        <div class="absolute inset-0 -z-10 bg-navy-950/45"></div>
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_center,rgb(7_17_30/0.55)_0%,rgb(7_17_30/0.15)_70%)]"></div>
        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy-950 from-5% via-navy-950/10 via-45% to-navy-950/45"></div>
        <div class="container reveal">
            <p class="inline-flex items-center gap-2 rounded-full border border-brass-300/40 bg-navy-950/50 px-4 py-1.5 text-xs font-bold uppercase tracking-[0.3em] text-brass-300 backdrop-blur">Rather book online?</p>
            <h2 class="mx-auto mt-5 max-w-3xl font-display text-4xl leading-tight [text-shadow:0_2px_24px_rgb(7_17_30/0.6)] md:text-6xl md:leading-none">Your yacht is <em class="text-brass-300">three minutes away</em></h2>
            <p class="mx-auto mt-5 max-w-xl text-white/85 [text-shadow:0_1px_12px_rgb(7_17_30/0.7)]">Live availability, the full price before you pay and instant confirmation — captain included.</p>
            <div class="mt-10 flex flex-col items-center justify-center gap-3 sm:flex-row">
                <a href="{{ route('yachts.index') }}" class="group inline-flex items-center gap-2 rounded-full bg-brass-400 px-8 py-4 text-sm font-bold text-navy-950 shadow-glow transition hover:-translate-y-0.5 hover:bg-brass-300">Browse yachts <i data-lucide="arrow-right" class="h-4 w-4 transition group-hover:translate-x-1"></i></a>
                <a href="{{ route('experiences.index') }}" class="inline-flex items-center gap-2 rounded-full border border-white/30 bg-navy-950/40 px-8 py-4 text-sm font-bold text-white backdrop-blur transition hover:bg-white hover:text-navy-950"><i data-lucide="sparkles" class="h-4 w-4"></i>See experiences</a>
            </div>
        </div>
    </section>
@endsection
