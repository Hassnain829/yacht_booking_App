@extends('layouts.admin', ['title' => 'Settings', 'active' => 'settings', 'page' => 'admin-settings'])

@use('App\Support\Money')

{{--
    Admin → Settings (PLAN 3.4.5; redesigned in 10.B.2). One form, saved once with a reason and the password, shown as
    tabs (ui/tabs.js). Each setting is a row that reads like a sentence — its name, what it does, a live example and
    its value — with a Change button: the box to type in opens only for the setting being changed, so the page is
    never a wall of inputs (the user, 2026-12-15). resources/js/pages/admin-settings.js opens / closes the rows, keeps
    the examples and values current, marks changed rows and counts them. A row with an error starts open; the tab
    with an error opens first. The boxes of closed rows are still in the form (hidden by CSS), so Save sends every
    value, as before.
--}}
@php
    $input = 'w-full rounded-xl border bg-white py-2.5 pl-4 text-sm text-navy-950 focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100';
    // What a number looks like when it isn't being changed.
    $show = function (string $unit, mixed $value): string {
        $value = (string) $value;

        return match ($unit) {
            '%' => $value.'%',
            'USD' => '$'.$value,
            'min' => $value.' min',
            'hours' => $value.' '.((int) $value === 1 ? 'hour' : 'hours').((int) $value >= 48 && (int) $value % 24 === 0 ? ' · '.((int) $value / 24).' days' : ''),
            default => $value,
        };
    };
    // tab key => [label, icon, what it is about, rows]; a number row = [form name, label, value, unit, min, max, step, plain words]
    $tabs = [
        'booking' => ['Booking & pricing', 'calendar-check', 'What guests pay on top of the boat\'s price, and how long a time is kept while they pay.', [
            ['tax_rate', 'Sales tax', Money::percentInput($settings['tax_rate_bp']), '%', 0, 25, '0.01', 'Added to every booking.'],
            ['weekend_markup', 'Weekend rate (Fri–Sun)', Money::percentInput($settings['weekend_multiplier_bp'] - 10000), '%', 0, 100, '0.01', 'Added to hourly rates on Fridays, Saturdays and Sundays, unless a boat sets its own.'],
            ['hold_minutes', 'Checkout hold', $settings['hold_minutes'], 'min', 5, 60, '1', 'How long a time is kept for a guest while they pay.'],
        ]],
        'owners' => ['Owners & money', 'wallet', 'Our commission on owner boats and when owners can be paid.', [
            ['commission', 'Commission', Money::percentInput($settings['commission_bp']), '%', 0, 50, '0.01', 'Our share of the charter price on owner boats. Can be changed per owner.'],
            ['payout_delay_hours', 'Earnings available after', $settings['payout_delay_hours'], 'hours', 0, 720, '1', 'Counted from the end of the trip. Gives time for a guest to report a problem first.'],
            ['complaint_window_hours', 'Complaint window', $settings['complaint_window_hours'], 'hours', 0, 720, '1', 'How long guests can report a problem after a trip.'],
            ['min_withdrawal', 'Minimum withdrawal', Money::input($settings['min_withdrawal_cents']), 'USD', 0, 10000, '0.01', 'The smallest amount an owner can ask to be paid.'],
        ]],
        'captains' => ['Captains', 'ship-wheel', 'How trips are offered to our captains and how they are looked after.', [
            ['captain_offer_hours', 'Trip offers stay open', $settings['captain_offer_hours'], 'hours', 1, 168, '1', 'The usual deadline when you ask captains to take a trip.'],
            ['captain_release_hours', 'Captains can give a trip back until', $settings['captain_release_hours'], 'hours', 0, 336, '1', 'Before the start. Closer than that, only you can take them off the trip.'],
            ['captain_ack_reminder_hours', 'Remind to acknowledge after', $settings['captain_ack_reminder_hours'], 'hours', 1, 72, '1', 'For trips you assign directly: the captain is reminded to confirm they saw it.'],
            ['captain_turnaround_minutes', 'Gap between a captain\'s trips', $settings['captain_turnaround_minutes'], 'min', 0, 240, '1', 'The rest a captain gets between two trips.'],
        ]],
        'extensions' => ['Trip extensions', 'clock-plus', 'Guests adding time while their trip is running.', [
            ['extension_cutoff_minutes', 'Extensions close', $settings['extension_cutoff_minutes'], 'min', 0, 120, '1', 'Before the trip ends.'],
            ['extension_hold_minutes', 'Extension hold', $settings['extension_hold_minutes'], 'min', 5, 30, '1', 'How long the extra time is kept while the guest pays.'],
            ['extension_max_trip_hours', 'Longest trip', $settings['extension_max_trip_hours'], 'hours', 2, 24, '1', 'A trip can\'t be extended past this length.'],
        ]],
        'business' => ['Business details', 'building-2', 'Your contact details on the website, in emails and on receipts — and the email for team alerts.', []],
    ];
    // Business rows = [form name, label, value, type, max length, required, plain words]
    $businessRows = [
        ['business_email', 'Business email', $settings['business_email'], 'email', 254, true, 'Shown on the website (footer, Contact page) and in emails. Team alerts (new bookings, refunds, reports, captain changes) and contact form messages also go here and to your bell.'],
        ['business_name', 'Business name', $settings['business_name'], 'text', 80, true, 'In the footer, emails, receipts and the legal pages.'],
        ['business_phone', 'Phone', $settings['business_phone'], 'tel', 30, true, 'In the header, footer, Contact page, checkout, emails and receipts. Digits, spaces and + ( ) - only.'],
        ['business_hours', 'Opening hours', $settings['business_hours'], 'text', 80, false, 'As guests read it, in the footer and on the Contact page. For example: Daily 8:00 AM – 9:00 PM. Leave empty to hide it.'],
        ['business_opens', 'Opens at', $settings['business_opens'], 'time', 5, true, 'Chicago time. The Contact page says "Open now" between this and the closing time.'],
        ['business_closes', 'Closes at', $settings['business_closes'], 'time', 5, true, 'Chicago time. Keep both in step with the opening hours above.'],
        ['business_office', 'Office address', $settings['business_office'], 'text', 160, false, 'In the footer and on the Contact page, with a map. Leave empty to hide both.'],
        ['business_tagline', 'Tagline', $settings['business_tagline'], 'text', 255, false, 'The line under the logo in the footer.'],
        ['social_instagram', 'Instagram', $settings['social_instagram'], 'url', 255, false, 'Your page\'s link (https://instagram.com/…). Shows a button in the footer and the handle above the home page photos. Leave empty to hide it.'],
        ['social_facebook', 'Facebook', $settings['social_facebook'], 'url', 255, false, 'Your page\'s link (https://facebook.com/…). Shows a button in the footer. Leave empty to hide it.'],
        ['social_youtube', 'YouTube', $settings['social_youtube'], 'url', 255, false, 'Your channel\'s link (https://youtube.com/…). Shows a button in the footer. Leave empty to hide it.'],
    ];
    $fieldsOf = [
        'booking' => ['tax_rate', 'weekend_markup', 'hold_minutes', 'gratuity_options', 'gratuity_options.*', 'default_gratuity'],
        'owners' => ['commission', 'payout_delay_hours', 'complaint_window_hours', 'min_withdrawal'],
        'captains' => ['captain_offer_hours', 'captain_release_hours', 'captain_ack_reminder_hours', 'captain_turnaround_minutes'],
        'extensions' => ['extension_cutoff_minutes', 'extension_hold_minutes', 'extension_max_trip_hours'],
        'business' => ['business_name', 'business_email', 'business_phone', 'business_hours', 'business_opens', 'business_closes', 'business_office', 'business_tagline', 'social_instagram', 'social_facebook', 'social_youtube'],
    ];
    $errorCount = fn (string $tab) => collect($fieldsOf[$tab])->filter(fn ($name) => $errors->has($name))->count();
    // Open the first tab with an error; else the one in the address (kept after saving); else the first.
    $wanted = is_string(request('tab')) && array_key_exists(request('tab'), $tabs) ? request('tab') : 'booking';
    $active = collect(array_keys($tabs))->first(fn ($tab) => $errorCount($tab) > 0) ?? $wanted;
    $options = old('gratuity_options') !== null ? array_map('intval', (array) old('gratuity_options')) : $settings['gratuity_options'];
    $gratuityError = $errors->first('gratuity_options') ?: ($errors->first('gratuity_options.*') ?: $errors->first('default_gratuity'));
    $tipList = collect($options)->sort()->map(fn ($pct) => $pct === 0 ? 'No tip' : $pct.'%')->implode(' · ');
    // Phones: a row of tabs at their own width (it scrolls); lg+: a full-width list.
    $tabOn = 'flex w-auto shrink-0 items-center gap-3 rounded-xl bg-navy-950 px-3 py-2.5 text-left text-white lg:w-full lg:shrink';
    $tabOff = 'flex w-auto shrink-0 items-center gap-3 rounded-xl bg-white px-3 py-2.5 text-left text-navy-700 ring-1 ring-navy-100 transition hover:bg-white lg:w-full lg:shrink lg:bg-transparent lg:ring-0';
    $row = 'setting-row grid gap-x-6 gap-y-3 py-5 first:pt-1 last:pb-1 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start';
    $changeBtn = 'inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-bold text-navy-800 ring-1 ring-navy-200 transition hover:bg-navy-950 hover:text-white hover:ring-navy-950';
@endphp

@section('content')
    <x-admin.page-header title="Settings" description="The business rules the whole site uses. Press Change next to a setting to edit it, then save once at the bottom. Changes apply to new bookings only — existing bookings keep the price and policy they were booked with." />

    {{-- Real since Phase 2.4: two-factor login is the admin's own choice (user decision 2026-11-22). --}}
    <section id="security" class="mt-6 flex flex-col gap-4 rounded-2xl bg-white p-5 shadow-xs ring-1 ring-navy-100 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-start gap-4">
            <span @class(['grid h-11 w-11 shrink-0 place-items-center rounded-full', 'bg-emerald-100 text-emerald-700' => $twoFactorOn, 'bg-amber-100 text-amber-700' => ! $twoFactorOn])><i data-lucide="shield-check" class="h-5 w-5"></i></span>
            <div class="max-w-2xl">
                <p class="flex flex-wrap items-center gap-2 text-sm font-bold text-navy-950">Two-factor login for your admin account <x-admin.pill :tone="$twoFactorOn ? 'success' : 'warning'">Two-factor login {{ $twoFactorOn ? 'on' : 'off' }}</x-admin.pill></p>
                <p class="mt-1 text-sm leading-relaxed text-navy-500">Your choice: when it is on, every login also asks for a 6-digit code from an authenticator app. Recommended on the live site — this account can approve payouts, refund payments and see every customer's details.</p>
            </div>
        </div>
        <x-button :href="route('account.two-factor')" variant="outline" icon-left="shield-check" class="shrink-0">{{ $twoFactorOn ? 'Manage or turn off' : 'Turn on two-factor login' }}</x-button>
    </section>

    <form method="POST" action="{{ route('admin.settings.update') }}" id="settings-form" class="mt-6" novalidate>
        @csrf
        @method('PUT')
        <input type="hidden" name="tab" value="{{ $active }}" data-settings-tab>

        <div class="grid gap-6 lg:grid-cols-[15rem_minmax(0,1fr)]">
            {{-- Tabs: a row that scrolls on phones, a list on the left from lg --}}
            <div class="no-scrollbar relative -mx-4 overflow-x-auto px-4 lg:mx-0 lg:overflow-visible lg:px-0">
                <div role="tablist" aria-label="Settings" aria-orientation="vertical" data-tabs data-tab-on="{{ $tabOn }}" data-tab-off="{{ $tabOff }}" class="flex gap-1 lg:sticky lg:top-24 lg:flex-col">
                    @foreach ($tabs as $key => [$label, $icon, $about])
                        <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" aria-selected="{{ $key === $active ? 'true' : 'false' }}" @if ($key !== $active) tabindex="-1" @endif data-tab-key="{{ $key }}" class="{{ $key === $active ? $tabOn : $tabOff }}">
                            <i data-lucide="{{ $icon }}" class="h-4 w-4 shrink-0"></i>
                            <span class="whitespace-nowrap text-sm font-bold lg:flex-1 lg:whitespace-normal">{{ $label }}</span>
                            @if ($errorCount($key) > 0)
                                <span class="rounded-full bg-red-600 px-1.5 text-[10px] font-extrabold text-white">{{ $errorCount($key) }}<span class="sr-only"> {{ Str::plural('error', $errorCount($key)) }}</span></span>
                            @endif
                            <span data-changed-dot hidden class="h-2 w-2 shrink-0 rounded-full bg-brass-400" title="Not saved yet"><span class="sr-only">Not saved yet</span></span>
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="min-w-0">
                @foreach ($tabs as $key => [$label, $icon, $about, $fields])
                    <section id="panel-{{ $key }}" role="tabpanel" aria-labelledby="tab-{{ $key }}" @if ($key !== $active) hidden @endif class="rounded-2xl bg-white shadow-xs ring-1 ring-navy-100">
                        <div class="border-b border-navy-100 px-5 py-4 md:px-6">
                            <h2 class="text-lg font-extrabold text-navy-950">{{ $label }}</h2>
                            <p class="mt-0.5 text-sm text-navy-500">{{ $about }}</p>
                        </div>
                        <div class="divide-y divide-navy-100 px-5 py-4 md:px-6">
                            @foreach ($fields as [$name, $fieldLabel, $value, $unit, $min, $max, $step, $words])
                                @php
                                    $current = old($name, $value);
                                    $bad = $errors->has($name);
                                @endphp
                                <div @class([$row, 'is-editing' => $bad]) data-setting-row>
                                    <div class="min-w-0">
                                        <label for="set-{{ $name }}" class="flex flex-wrap items-center gap-2 text-sm font-bold text-navy-900">{{ $fieldLabel }}<span data-changed-chip class="rounded-full bg-brass-100 px-2 py-0.5 text-[10px] font-bold text-brass-800">Not saved yet</span></label>
                                        <p class="mt-0.5 text-sm leading-relaxed text-navy-500">{{ $words }}</p>
                                        <p id="set-{{ $name }}-example" data-example-for="{{ $name }}" class="mt-2 text-xs leading-relaxed text-navy-600 empty:hidden"></p>
                                        @if ($bad)
                                            <p data-field-error id="set-{{ $name }}-error" class="mt-1.5 text-xs font-semibold text-red-600">{{ $errors->first($name) }}</p>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-3 sm:justify-end">
                                        <span data-view class="text-lg font-extrabold text-navy-950">{{ $show($unit, $current) }}</span>
                                        <div data-editor class="relative w-40">
                                            <input id="set-{{ $name }}" name="{{ $name }}" type="number" inputmode="decimal" step="{{ $step }}" min="{{ $min }}" max="{{ $max }}" required value="{{ $current }}" data-setting="{{ $name }}" data-unit="{{ $unit }}"
                                                   aria-describedby="set-{{ $name }}-example{{ $bad ? ' set-'.$name.'-error' : '' }}" @if ($bad) aria-invalid="true" @endif
                                                   @class([$input, 'pr-14', 'border-red-500' => $bad, 'border-navy-200' => ! $bad])>
                                            <span class="pointer-events-none absolute right-4 top-1/2 -translate-y-1/2 text-xs font-bold text-navy-400">{{ $unit }}</span>
                                        </div>
                                        <button type="button" data-edit class="{{ $changeBtn }}" aria-controls="set-{{ $name }}"><span data-edit-label>{{ $bad ? 'Done' : 'Change' }}</span></button>
                                        <button type="button" data-undo class="text-xs font-bold text-navy-500 underline-offset-2 hover:text-navy-950 hover:underline">Undo</button>
                                    </div>
                                </div>
                            @endforeach

                            @if ($key === 'booking')
                                {{-- Tip options: one row; its editor holds the boxes and the default. --}}
                                <div @class([$row, 'is-editing' => (bool) $gratuityError]) data-setting-row data-gratuity-row>
                                    <div class="min-w-0">
                                        <p class="flex flex-wrap items-center gap-2 text-sm font-bold text-navy-900">Tip options at checkout<span data-changed-chip class="rounded-full bg-brass-100 px-2 py-0.5 text-[10px] font-bold text-brass-800">Not saved yet</span></p>
                                        <p class="mt-0.5 text-sm leading-relaxed text-navy-500">The tip choices guests see when they pay, and the one picked for them. 100% of the tip goes to the captain and crew.</p>
                                        <p data-example-for="gratuity" class="mt-2 text-xs leading-relaxed text-navy-600 empty:hidden"></p>
                                        @if ($gratuityError)
                                            <p data-field-error class="mt-1.5 text-xs font-semibold text-red-600">{{ $gratuityError }}</p>
                                        @endif
                                        <div data-editor class="mt-4">
                                            <fieldset>
                                                <legend class="sr-only">Tip options</legend>
                                                <div class="flex flex-wrap gap-2">
                                                    @foreach ($gratuityChoices as $pct)
                                                        <label class="flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold ring-1 ring-navy-200 transition hover:ring-navy-400 has-[:checked]:bg-navy-950 has-[:checked]:text-white has-[:checked]:ring-navy-950">
                                                            <input type="checkbox" name="gratuity_options[]" value="{{ $pct }}" @checked(in_array($pct, $options, true)) class="h-4 w-4 accent-brass-400" data-gratuity-option>{{ $pct === 0 ? 'No tip (0%)' : $pct.'%' }}
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </fieldset>
                                            <x-form.select name="default_gratuity" label="Picked for guests" :options="collect($gratuityChoices)->mapWithKeys(fn ($p) => [$p => $p === 0 ? 'No tip' : $p.'%'])->all()" :value="$settings['default_gratuity']" required class="mt-4 max-w-xs" hint="Must be one of the options ticked above." />
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-3 sm:justify-end">
                                        <span data-view data-gratuity-view class="text-sm font-extrabold text-navy-950">{{ $tipList }}</span>
                                        <button type="button" data-edit class="{{ $changeBtn }}"><span data-edit-label>{{ $gratuityError ? 'Done' : 'Change' }}</span></button>
                                        <button type="button" data-undo class="text-xs font-bold text-navy-500 underline-offset-2 hover:text-navy-950 hover:underline">Undo</button>
                                    </div>
                                </div>
                            @endif

                            @if ($key === 'business')
                                <p class="flex items-start gap-3 rounded-xl bg-brass-50 p-4 text-sm leading-relaxed text-navy-700 ring-1 ring-brass-200">
                                    <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0 text-brass-600"></i>
                                    <span>These details are what guests see: the website's header, footer and Contact page, the emails we send, receipts and calendar files. A change shows on the website as soon as you save.</span>
                                </p>
                                @foreach ($businessRows as [$name, $fieldLabel, $value, $type, $maxLength, $required, $words])
                                    @php
                                        $current = old($name, $value);
                                        $bad = $errors->has($name);
                                    @endphp
                                    <div @class([$row, 'is-editing' => $bad]) data-setting-row>
                                        <div class="min-w-0">
                                            <label for="set-{{ $name }}" class="flex flex-wrap items-center gap-2 text-sm font-bold text-navy-900">{{ $fieldLabel }}<span data-changed-chip class="rounded-full bg-brass-100 px-2 py-0.5 text-[10px] font-bold text-brass-800">Not saved yet</span></label>
                                            <p class="mt-0.5 text-sm leading-relaxed text-navy-500">{{ $words }}</p>
                                            <p data-view class="mt-2 break-words font-semibold text-navy-950">{{ filled($current) ? $current : 'Not set' }}</p>
                                            <div data-editor class="mt-2">
                                                <input id="set-{{ $name }}" name="{{ $name }}" type="{{ $type }}" maxlength="{{ $maxLength }}" @if ($required) required @endif value="{{ $current }}" data-text-setting
                                                       @if ($bad) aria-invalid="true" aria-describedby="set-{{ $name }}-error" @endif
                                                       @class([$input, 'pr-4', 'border-red-500' => $bad, 'border-navy-200' => ! $bad])>
                                            </div>
                                            @if ($bad)
                                                <p data-field-error id="set-{{ $name }}-error" class="mt-1.5 text-xs font-semibold text-red-600">{{ $errors->first($name) }}</p>
                                            @endif
                                        </div>
                                        <div class="flex items-center gap-3 sm:justify-end">
                                            <button type="button" data-edit class="{{ $changeBtn }}" aria-controls="set-{{ $name }}"><span data-edit-label>{{ $bad ? 'Done' : 'Change' }}</span></button>
                                            <button type="button" data-undo class="text-xs font-bold text-navy-500 underline-offset-2 hover:text-navy-950 hover:underline">Undo</button>
                                        </div>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </section>
                @endforeach

                {{-- Save: every tab is in this one form; the reason and the password are asked once. --}}
                <section class="mt-6 rounded-2xl bg-white shadow-xs ring-1 ring-navy-100">
                    <div class="border-b border-navy-100 px-5 py-4 md:px-6">
                        <h2 class="text-lg font-extrabold text-navy-950">Save your changes</h2>
                        <p class="mt-0.5 text-sm text-navy-500">Saves every tab at once. Write why — it goes in the audit log with the old and new values.</p>
                    </div>
                    <div class="p-5 md:p-6">
                        <x-admin.confirm-fields placeholder="Why are you changing these settings?" />
                        <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <p class="text-sm font-semibold text-navy-500" data-unsaved aria-live="polite">No changes yet.</p>
                            <x-button type="submit" variant="dark" size="lg" icon-left="check">Save settings</x-button>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </form>
@endsection
