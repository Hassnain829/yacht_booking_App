{{--
    List your boat — the start page (PLAN 6.1, like Boatsetter's "Tell us a little about your boat"), in the wizard's
    split design. Where the boat is (our Chicago harbors, or Other), year, make, model and length → a rule-based
    estimate of monthly earnings (App\Support\Listing\EarningsEstimate; resources/js/pages/list-start.js keeps it live).

    A guest's "Continue" reloads this page with the answers in the address (so the server keeps them as url.intended)
    and the log in / sign up dialog opens at once (list-start.js); after it they come straight back to their answers.
    A signed-in customer / owner with a confirmed email gets "Get started" (POST /list-your-boat → StartListing → the
    wizard); an unconfirmed email is asked to confirm first and comes back here from the link.
--}}
@extends('layouts.focus', [
    'title' => 'List Your Boat',
    'description' => 'List your boat or yacht on Chicago Yacht Booking and earn from captained charters, with secure payouts and full control of your calendar.',
    'page' => 'list-start',
    'mainClass' => 'pt-16',
])

@php
    $user = auth()->user();
    $verified = $user?->hasVerifiedEmail() ?? false;
    $value = fn (string $key) => old($key, is_string(request($key)) ? request($key) : '');
    $answered = $value('harbor') !== '' && $value('year') !== '' && $value('make') !== '' && $value('model') !== '' && $value('length_ft') !== '';
    $estimate = App\Support\Listing\EarningsEstimate::monthlyCents((int) $value('length_ft') ?: null, (int) $value('year') ?: null, $startData['commissionBp']);
    $years = range($startData['year'] + 1, $startData['year'] - 75);
    $field = 'mt-2 w-full rounded-xl border border-navy-200 bg-white px-4 py-3.5 text-sm text-navy-950 placeholder:text-navy-300 focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100';
    // 10.A: the selects are the site's dropdowns (ui/select-menu.js) inside a field box (data-field) that looks like the inputs.
    $box = 'mt-2 flex items-center gap-3 rounded-xl border border-navy-200 bg-white px-4 py-3.5 transition hover:border-navy-400 focus-within:border-navy-950 focus-within:ring-4 focus-within:ring-navy-100';
    $control = 'w-full min-w-0 cursor-pointer bg-transparent text-sm text-navy-950 focus:outline-hidden';
    $guest = $user === null;
    $boatName = trim($value('year').' '.($value('make') === 'Other' ? $value('make_other') : $value('make')).' '.$value('model'));
@endphp

@section('header')
    <header class="fixed inset-x-0 top-0 z-50 bg-navy-950 text-white shadow-lg shadow-navy-950/20">
        <div class="flex h-16 items-center justify-between gap-4 px-4 md:px-8">
            <x-logo size="sm" />
            <div class="flex items-center gap-4 text-sm md:gap-6">
                <p class="hidden items-center gap-2 text-white/70 md:flex" title="A rough guide from boats of a similar size in Chicago">
                    Estimated monthly earnings: <strong id="earnings" class="text-brass-300">{{ $estimate ? money($estimate, 'never') : '—' }}</strong>
                </p>
                <a href="{{ route('contact') }}" target="_blank" rel="noopener" class="hidden font-semibold text-white/80 hover:text-white sm:inline">Support</a>
                <a href="{{ $user && $user->isOwner() ? route('owner.boats.index') : route('home') }}" class="rounded-full border border-white/20 px-4 py-2 text-sm font-bold transition hover:bg-white hover:text-navy-950">Exit</a>
            </div>
        </div>
    </header>
@endsection

@section('content')
    <div class="grid grid-cols-1 lg:min-h-[calc(100vh-4rem)] lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]">
        <section class="relative isolate overflow-hidden bg-navy-950 text-white lg:sticky lg:top-16 lg:h-[calc(100vh-4rem)]">
            <img src="{{ asset('images/site/list-boat-panel.webp') }}" alt="" class="absolute inset-0 -z-20 h-full w-full object-cover opacity-30">
            <div class="absolute inset-0 -z-10 bg-gradient-to-br from-navy-950 via-navy-950/90 to-navy-900/75"></div>
            <div class="pointer-events-none absolute -left-24 -top-24 -z-10 h-72 w-72 rounded-full bg-brass-400/10 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-32 -right-32 -z-10 h-96 w-96 rounded-full bg-brass-400/15 blur-3xl"></div>
            <div class="no-scrollbar flex h-full flex-col justify-center overflow-y-auto px-6 py-10 sm:px-10 md:py-14 xl:px-20">
                <p class="flex items-center gap-3 text-[11px] font-bold uppercase tracking-[0.25em] text-brass-300"><span class="h-px w-8 bg-brass-400"></span>List your boat</p>
                <h1 class="mt-4 font-display text-3xl leading-tight md:text-5xl md:leading-none">Tell us a little about your boat</h1>
                <p class="mt-5 max-w-lg text-sm leading-relaxed text-white/70 md:text-base md:leading-6">Earn from captained charters on Lake Michigan and the Chicago River. You set the schedule; we bring the guests, handle payments and send a licensed captain when you need one.</p>
                <div class="mt-10 rounded-3xl border border-white/10 bg-white/[0.06] p-6 backdrop-blur">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-brass-300">Estimated monthly earnings</p>
                    <p class="mt-2 font-display text-5xl text-white" data-estimate>{{ $estimate ? money($estimate, 'never') : '—' }}</p>
                    <p class="mt-3 text-xs leading-relaxed text-white/60" data-estimate-note>{{ $estimate ? 'A rough guide for a boat this size in Chicago in season, after our commission. Your own price and calendar decide the rest.' : 'Add your boat\'s length to see a rough estimate.' }}</p>
                </div>
                <ul class="mt-8 hidden space-y-3 text-sm text-white/80 md:block">
                    @foreach ([['ship-wheel', 'Vetted USCG captains on every trip'], ['shield-check', 'Secure payments and payouts'], ['calendar-check', 'You control the calendar']] as [$icon, $text])
                        <li class="flex items-center gap-3"><i data-lucide="{{ $icon }}" class="h-5 w-5 shrink-0 text-brass-300"></i>{{ $text }}</li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section class="flex bg-white px-5 py-10 sm:px-10 md:py-14 lg:items-center xl:px-16">
            <div class="mx-auto w-full max-w-2xl">
                @if (! $guest && $answered && $canList && $verified && $drafts->isEmpty())
                    <p class="mb-6 flex items-start gap-3 rounded-2xl bg-emerald-50 p-4 text-sm leading-relaxed text-emerald-900 ring-1 ring-emerald-200" role="status"><i data-lucide="circle-check" class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600"></i><span>You're signed in, {{ $user->first_name }}. Your answers are kept: check them and press <strong>Get started</strong> to open your listing.</span></p>
                @endif
                @if (session('status'))
                    <p class="mb-6 rounded-2xl bg-emerald-50 p-4 text-sm font-semibold text-emerald-800 ring-1 ring-emerald-200" role="status">{{ session('status') }}</p>
                @endif

                @if ($drafts->isNotEmpty())
                    <div class="mb-8 rounded-2xl bg-brass-50 p-5 ring-1 ring-brass-200">
                        <p class="text-sm font-bold text-navy-950">Continue where you left off</p>
                        <ul class="mt-3 space-y-2">
                            @foreach ($drafts as $draft)
                                <li><a href="{{ route('listing.edit', $draft) }}" class="flex items-center justify-between gap-3 rounded-xl bg-white px-4 py-3 text-sm font-semibold text-navy-900 ring-1 ring-brass-200 hover:ring-brass-400"><span class="min-w-0 truncate">{{ $draft->title }}</span><span class="shrink-0 text-xs text-navy-500">Updated {{ $draft->updated_at->setTimezone(config('app.display_timezone'))->format('M j') }}</span></a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form id="start-form" novalidate method="{{ $guest ? 'GET' : 'POST' }}" action="{{ $guest ? route('list-your-boat') : route('listing.store') }}" class="space-y-5" data-start="{{ json_encode($startData) }}">
                    @unless ($guest)
                        @csrf
                        <input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
                    @endunless
                    <h2 class="text-lg font-extrabold text-navy-950">Your boat</h2>
                    <div>
                        <label for="ls-harbor" class="text-sm font-bold text-navy-800">Where is your boat kept? <span class="text-brass-600">*</span></label>
                        <div class="{{ $box }}" data-field>
                        <i data-lucide="map-pin" class="h-4 w-4 shrink-0 text-brass-500"></i>
                        <select id="ls-harbor" name="harbor" required data-select-menu class="{{ $control }}">
                            <option value="">Select…</option>
                            @foreach ($harbors as $harbor)
                                <option value="{{ $harbor->slug }}" @selected($value('harbor') === $harbor->slug)>{{ $harbor->listingLabel() }}</option>
                            @endforeach
                            <option value="other" @selected($value('harbor') === 'other')>Another marina or address in the Chicago area</option>
                        </select>
                        </div>
                        @error('harbor')<span class="mt-1.5 block text-xs font-semibold text-red-600" data-field-error>{{ $message }}</span>@enderror
                    </div>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="ls-year" class="text-sm font-bold text-navy-800">Year <span class="text-brass-600">*</span></label>
                            <div class="{{ $box }}" data-field>
                            <i data-lucide="calendar-days" class="h-4 w-4 shrink-0 text-brass-500"></i>
                            <select id="ls-year" name="year" required data-select-menu class="{{ $control }}" data-estimate-input>
                                <option value="">Select…</option>
                                @foreach ($years as $year)
                                    <option value="{{ $year }}" @selected((string) $value('year') === (string) $year)>{{ $year }}</option>
                                @endforeach
                            </select>
                            </div>
                            @error('year')<span class="mt-1.5 block text-xs font-semibold text-red-600" data-field-error>{{ $message }}</span>@enderror
                        </div>
                        <label class="block">
                            <span class="text-sm font-bold text-navy-800">Length (ft) <span class="text-brass-600">*</span></span>
                            <input type="number" name="length_ft" required min="8" max="400" inputmode="numeric" value="{{ $value('length_ft') }}" placeholder="e.g. 38" class="{{ $field }}" data-estimate-input>
                            @error('length_ft')<span class="mt-1.5 block text-xs font-semibold text-red-600" data-field-error>{{ $message }}</span>@enderror
                        </label>
                        <div>
                            <label for="ls-make" class="text-sm font-bold text-navy-800">Make <span class="text-brass-600">*</span></label>
                            <div class="{{ $box }}" data-field>
                            <i data-lucide="sailboat" class="h-4 w-4 shrink-0 text-brass-500"></i>
                            <select id="ls-make" name="make" required data-select-menu class="{{ $control }}" data-make>
                                <option value="">Select…</option>
                                @foreach ($makes as $make)
                                    <option value="{{ $make }}" @selected($value('make') === $make)>{{ $make }}</option>
                                @endforeach
                            </select>
                            </div>
                            @error('make')<span class="mt-1.5 block text-xs font-semibold text-red-600" data-field-error>{{ $message }}</span>@enderror
                        </div>
                        <label @class(['block', 'hidden' => $value('make') !== 'Other']) data-make-other>
                            <span class="text-sm font-bold text-navy-800">Enter the make <span class="text-brass-600">*</span></span>
                            <input type="text" name="make_other" maxlength="60" value="{{ $value('make_other') }}" class="{{ $field }}">
                            @error('make_other')<span class="mt-1.5 block text-xs font-semibold text-red-600" data-field-error>{{ $message }}</span>@enderror
                        </label>
                        <label class="block sm:col-span-2">
                            <span class="text-sm font-bold text-navy-800">Model <span class="text-brass-600">*</span></span>
                            <input type="text" name="model" required maxlength="80" value="{{ $value('model') }}" placeholder="e.g. 340 Sundancer" class="{{ $field }}">
                            @error('model')<span class="mt-1.5 block text-xs font-semibold text-red-600" data-field-error>{{ $message }}</span>@enderror
                        </label>
                    </div>

                    @if ($guest)
                        <x-button type="submit" size="block" icon="arrow-right">Continue</x-button>
                    @elseif (! $canList)
                        <p class="rounded-2xl bg-navy-50 p-4 text-sm text-navy-700">You're signed in as an admin. House boats are added in <a href="{{ route('admin.boats.index') }}" class="font-bold text-navy-950 underline">Admin → Boats</a>.</p>
                    @elseif (! $verified)
                        <div class="rounded-2xl bg-amber-50 p-5 text-sm leading-relaxed text-amber-900 ring-1 ring-amber-200">
                            <p>Please confirm <strong>{{ $user->email }}</strong> with the link we emailed you, then come back to this page to get started.</p>
                        </div>
                    @else
                        <x-button type="submit" size="block" icon="arrow-right">Get started</x-button>
                        <p class="text-center text-xs text-navy-500">You'll be done in about 15 minutes. Your draft is saved as you go.</p>
                    @endif
                </form>

                @if ($guest && $answered)
                    <p class="mt-6 text-center text-sm text-navy-500">Next: <button type="button" data-open-auth class="font-bold text-brass-600 underline underline-offset-2 hover:text-brass-700">log in or create a free account</button> to start your listing.</p>
                @elseif ($guest)
                    <p class="mt-6 text-center text-sm text-navy-500">Already listing with us? <a href="{{ route('login') }}" class="font-bold text-brass-600 hover:text-brass-700">Log in</a></p>
                @elseif (! $verified && $canList)
                    <form method="POST" action="{{ route('verification.send') }}" class="mt-4 text-center">
                        @csrf
                        <button type="submit" class="text-sm font-bold text-brass-600 underline underline-offset-2 hover:text-brass-700">Send the link again</button>
                    </form>
                @endif
            </div>
        </section>
    </div>
@endsection

@if ($guest)
    @push('modals')
        {{-- Log in / sign up (6.1, user 2026-11-29: a dialog, not a block below the fold). Opens by itself once the answers are in. --}}
        <dialog id="auth-dialog" aria-labelledby="auth-dialog-title" @if ($answered) data-open-on-load @endif class="no-scrollbar m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-xl overflow-y-auto rounded-[2rem] bg-white p-0 text-navy-900 shadow-2xl backdrop:bg-navy-950/70">
            <div class="relative p-6 md:p-8">
                <button type="button" data-close-dialog class="absolute right-4 top-4 grid h-10 w-10 place-items-center rounded-full text-navy-500 transition hover:bg-navy-50 hover:text-navy-950" aria-label="Close"><i data-lucide="x" class="h-5 w-5"></i></button>
                <p class="flex items-center gap-3 text-[11px] font-bold uppercase tracking-[0.25em] text-brass-600"><span class="h-px w-8 bg-brass-400"></span>One last step</p>
                <h2 id="auth-dialog-title" class="mt-3 pr-10 font-display text-3xl leading-tight text-navy-950">Log in or create a free account</h2>
                <p class="mt-2 text-sm leading-relaxed text-navy-600">
                    @if ($answered && $boatName !== '')
                        We've kept your answers for the <strong class="text-navy-950">{{ $boatName }}</strong>{{ $estimate ? ' (about '.money($estimate, 'never').' a month)' : '' }}. You'll come straight back to start your listing.
                    @else
                        You'll come straight back here to start your listing.
                    @endif
                </p>
                <x-auth-inline bare class="mt-6" login-cta="Log in and continue" register-cta="Create account and continue" phone-hint="We'll text you about bookings for your boat." />
            </div>
        </dialog>
    @endpush
@endif
