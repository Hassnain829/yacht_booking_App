@extends('layouts.app', [
    'title' => 'Availability',
    'page' => 'owner',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

{{-- Manage a boat → Availability (6.5): start times per weekday, advance notice, trips a day. Live at once. --}}
@use('App\Support\StartTimes')
@php
    $names = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];
    $times = collect(StartTimes::grid())->mapWithKeys(fn (string $time) => [$time => StartTimes::label($time)])->all();
    $select = 'w-full rounded-xl border border-navy-200 bg-white px-3 py-2.5 text-sm font-semibold text-navy-900 focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100';
    $old = fn (string $key, $default) => old($key, $default);
@endphp

@section('content')
    <x-owner.shell active="boats" heading="Manage your boat">
        @include('owner.manage.frame')

        <form method="POST" action="{{ route('owner.boats.availability.update', $boat) }}" class="mt-6 space-y-6">
            @csrf
            @method('PUT')
            <section class="rounded-3xl bg-white p-5 shadow-xs ring-1 ring-navy-100 sm:p-6">
                <h2 class="text-lg font-extrabold text-navy-950">Days and start times</h2>
                <p class="mt-1 text-sm text-navy-500">Guests can start a trip every half hour between the first and last time you choose. Our team may limit times for sunrise and sunset.</p>
                @error('days')<p class="mt-3 text-sm font-semibold text-red-600" data-field-error>{{ $message }}</p>@enderror
                <div class="mt-5 space-y-3">
                    @foreach ($names as $key => $name)
                        @php $on = (bool) $old("days.$key.on", $days[$key]['on']); @endphp
                        <div class="grid grid-cols-[auto_1fr] items-center gap-x-4 gap-y-2 rounded-2xl bg-navy-50/70 px-4 py-3 sm:grid-cols-[9rem_1fr]">
                            <label class="flex items-center gap-3 text-sm font-bold text-navy-950">
                                <input type="hidden" name="days[{{ $key }}][on]" value="0">
                                <input type="checkbox" name="days[{{ $key }}][on]" value="1" @checked($on) class="h-5 w-5 rounded border-navy-300 text-navy-950">
                                {{ $name }}
                            </label>
                            <div class="col-span-2 flex items-center gap-2 sm:col-span-1">
                                <label class="sr-only" for="day-{{ $key }}-start">{{ $name }} first start time</label>
                                <select id="day-{{ $key }}-start" name="days[{{ $key }}][start]" class="{{ $select }}">
                                    @foreach ($times as $value => $label)
                                        <option value="{{ $value }}" @selected($old("days.$key.start", $days[$key]['start']) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <span class="text-xs font-semibold text-navy-400">to</span>
                                <label class="sr-only" for="day-{{ $key }}-end">{{ $name }} last start time</label>
                                <select id="day-{{ $key }}-end" name="days[{{ $key }}][end]" class="{{ $select }}">
                                    @foreach ($times as $value => $label)
                                        <option value="{{ $value }}" @selected($old("days.$key.end", $days[$key]['end']) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @error("days.$key")<p class="col-span-2 text-xs font-semibold text-red-600" data-field-error>{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="grid gap-6 rounded-3xl bg-white p-5 shadow-xs ring-1 ring-navy-100 sm:grid-cols-2 sm:p-6">
                <div>
                    <h2 class="text-lg font-extrabold text-navy-950">Advance notice</h2>
                    <p class="mt-1 text-sm text-navy-500">How long before a trip guests can book it.</p>
                    <x-form.select name="advance_notice" label="Notice" class="mt-3" :options="collect(config('listing.advance_notice'))->mapWithKeys(fn ($o) => [$o[0] => $o[1]])->all()" :value="$old('advance_notice', $notice)" required />
                </div>
                <div>
                    <h2 class="text-lg font-extrabold text-navy-950">Several trips a day</h2>
                    <p class="mt-1 text-sm text-navy-500">Allow more than one booking on the same day.</p>
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        @foreach (['yes' => 'Yes', 'no' => 'No'] as $value => $label)
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl px-4 py-3 text-sm font-bold ring-2 ring-navy-100 has-checked:ring-navy-950">
                                <input type="radio" name="allow" value="{{ $value }}" @checked($old('allow', $multiple ? 'yes' : 'no') === $value) class="h-4 w-4 text-navy-950">{{ $label }}
                            </label>
                        @endforeach
                    </div>
                    <x-form.select name="buffer" label="Time between trips" class="mt-3" :options="collect(config('listing.buffers'))->mapWithKeys(fn ($o) => [$o[0] => $o[1]])->all()" :value="$old('buffer', $buffer)" />
                </div>
            </section>

            <div class="flex justify-end">
                <x-button type="submit" size="lg" icon="check">Save availability</x-button>
            </div>
        </form>
    </x-owner.shell>
@endsection
