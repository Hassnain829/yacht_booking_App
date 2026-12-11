@extends('layouts.app', [
    'title' => 'Durations & pricing',
    'page' => 'owner-pricing',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

{{--
    Manage a boat → Durations & pricing (6.5, Boatsetter-style): the lengths offered, a package price per length —
    Suggested from our Chicago rate table or Custom — the owner captain's price per length, and what the owner earns.
    On a live boat the new prices wait for the team (6.6). pages/owner-pricing.js keeps the toggle and estimates live.
--}}
@php
    $p = $pricingData;
    $field = 'w-full rounded-xl border border-navy-200 bg-white px-3 py-2.5 text-sm text-navy-950 focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100 read-only:bg-navy-50 read-only:text-navy-500';
    $offered = old('durations', $p['durations']);
    $mode = old('mode', $p['mode']);
@endphp

@section('content')
    <x-owner.shell active="boats" heading="Manage your boat">
        @include('owner.manage.frame')

        <form method="POST" action="{{ route('owner.boats.pricing.update', $boat) }}" class="mt-6 space-y-6" id="pricing-form" data-pricing="{{ json_encode($p) }}">
            @csrf
            @method('PUT')
            @if ($staged)
                <p class="rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">These are the prices you sent to our team. Guests see your current prices until they are approved.</p>
            @endif

            <section class="rounded-3xl bg-white p-5 shadow-xs ring-1 ring-navy-100 sm:p-6">
                <h2 class="text-lg font-extrabold text-navy-950">How do you want to price your boat?</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach (['suggested' => ['Suggested prices', 'From our Chicago rate table for a '.$boat->length_ft.' ft boat. Easy to keep competitive.'], 'custom' => ['Custom prices', 'Set your own price for each trip length.']] as $value => [$title, $text])
                        <label class="flex cursor-pointer items-start gap-3 rounded-2xl p-4 ring-2 ring-navy-100 transition has-checked:bg-navy-950 has-checked:text-white has-checked:ring-navy-950">
                            <input type="radio" name="mode" value="{{ $value }}" @checked($mode === $value) class="mt-1 h-4 w-4" data-mode>
                            <span><span class="block text-sm font-bold">{{ $title }}</span><span class="mt-0.5 block text-xs opacity-70">{{ $text }}</span></span>
                        </label>
                    @endforeach
                </div>
            </section>

            <section class="rounded-3xl bg-white p-5 shadow-xs ring-1 ring-navy-100 sm:p-6">
                <h2 class="text-lg font-extrabold text-navy-950">Trip lengths and prices</h2>
                <p class="mt-1 text-sm text-navy-500">Tick the lengths you offer. Each has its own package price{{ $p['ownerCaptain'] ? ', plus your captain\'s price' : '' }}.</p>
                @error('durations')<p class="mt-3 text-sm font-semibold text-red-600" data-field-error>{{ $message }}</p>@enderror
                <div class="no-scrollbar relative mt-5 overflow-x-auto">
                    <table class="w-full min-w-[34rem] text-left text-sm">
                        <thead class="text-[11px] uppercase tracking-wider text-navy-400">
                            <tr><th scope="col" class="pb-2 font-bold">Length</th><th scope="col" class="pb-2 font-bold">Package price (USD)</th>@if ($p['ownerCaptain'])<th scope="col" class="pb-2 font-bold">Captain (USD)</th>@endif<th scope="col" class="pb-2 text-right font-bold">You earn</th></tr>
                        </thead>
                        <tbody class="divide-y divide-navy-100">
                            @foreach ($p['lengths'] as $hours)
                                <tr data-length="{{ $hours }}">
                                    <td class="py-3 pr-3">
                                        <label class="flex items-center gap-2 font-bold text-navy-950"><input type="checkbox" name="durations[]" value="{{ $hours }}" @checked(in_array($hours, array_map('intval', (array) $offered), true)) class="h-4 w-4 rounded border-navy-300" data-duration>{{ $hours }} hours</label>
                                    </td>
                                    <td class="py-3 pr-3">
                                        <label class="sr-only" for="price-{{ $hours }}">{{ $hours }} hours price</label>
                                        <input id="price-{{ $hours }}" name="prices[{{ $hours }}]" value="{{ old("prices.$hours", $p['prices'][$hours] ?? '') }}" inputmode="decimal" maxlength="10" class="{{ $field }}" data-price>
                                        @error("prices.$hours")<span class="mt-1 block text-xs font-semibold text-red-600" data-field-error>{{ $message }}</span>@enderror
                                    </td>
                                    @if ($p['ownerCaptain'])
                                        <td class="py-3 pr-3">
                                            <label class="sr-only" for="captain-{{ $hours }}">{{ $hours }} hours captain price</label>
                                            <input id="captain-{{ $hours }}" name="captain_prices[{{ $hours }}]" value="{{ old("captain_prices.$hours", $p['captainPrices'][$hours] ?? '') }}" inputmode="decimal" maxlength="10" class="{{ $field }}" data-captain>
                                            @error("captain_prices.$hours")<span class="mt-1 block text-xs font-semibold text-red-600" data-field-error>{{ $message }}</span>@enderror
                                        </td>
                                    @endif
                                    <td class="py-3 text-right font-extrabold text-navy-950" data-earn>—</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="grid gap-5 rounded-3xl bg-white p-5 shadow-xs ring-1 ring-navy-100 sm:grid-cols-2 sm:p-6">
                <x-form.select name="min_hours" label="Shortest trip" :options="collect($p['lengths'])->mapWithKeys(fn ($h) => [$h => $h.' hours'])->all()" :value="old('min_hours', $p['minHours'])" required />
                <x-form.input name="hourly" label="Hourly rate (USD)" :value="old('hourly', $p['hourly'])" inputmode="decimal" maxlength="10" hint="Shown as &quot;from $X/hr&quot; and used for any length without a package price." data-hourly />
                <x-form.select name="weekend_markup_bp" label="Weekend markup (Fri–Sun)" :options="collect($p['markups'])->mapWithKeys(fn ($bp) => [$bp => $bp ? '+'.App\Support\Money::percent($bp) : 'None'])->all()" :value="old('weekend_markup_bp', $p['markupBp'])" required />
                <x-form.input name="cleaning_fee" label="Fuel & cleaning fee (USD)" :value="old('cleaning_fee', $p['cleaning'])" inputmode="decimal" maxlength="10" hint="Once per trip, paid to you in full." data-cleaning />
            </section>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs text-navy-500">Our commission is {{ App\Support\Money::percent($p['commissionBp']) }} of the charter price. New prices go live once our team approves them.</p>
                <x-button type="submit" size="lg" icon="check">Send prices for approval</x-button>
            </div>
        </form>
    </x-owner.shell>
@endsection
