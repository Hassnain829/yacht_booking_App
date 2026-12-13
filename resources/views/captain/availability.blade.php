@extends('layouts.app', [
    'title' => 'Availability',
    'page' => 'captain',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

@php
    $today = now(config('app.display_timezone'))->toDateString();
@endphp

@section('content')
    <x-captain.shell active="availability" heading="Availability" :unread="$unread" intro="Mark the days you can't work. You won't get trip offers on those days, and our team won't give you trips then.">
        <div class="mt-10 grid gap-6 lg:grid-cols-[1fr_1.2fr]">
            <section class="rounded-[2rem] bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-8">
                <h2 class="font-display text-2xl text-navy-950">Add days off</h2>
                <form method="POST" action="{{ route('captain.availability.store') }}" class="mt-6 space-y-5">
                    @csrf
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-form.input name="first_day" type="date" label="First day" required :min="$today" />
                        <x-form.input name="last_day" type="date" label="Last day" required :min="$today" />
                    </div>
                    <x-form.input name="reason" label="Note for our team (optional)" maxlength="120" placeholder="e.g. Family wedding" />
                    <x-button type="submit" variant="dark" icon-left="calendar-plus">Save days off</x-button>
                </form>
            </section>

            <section class="rounded-[2rem] bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-8">
                <h2 class="font-display text-2xl text-navy-950">Your days off</h2>
                <ul class="mt-4 divide-y divide-navy-100">
                    @forelse ($daysOff as $off)
                        @php
                            $first = $off->starts_at->setTimezone(config('app.display_timezone'));
                            $last = $off->ends_at->setTimezone(config('app.display_timezone'))->subDay();
                        @endphp
                        <li class="flex items-center gap-4 py-4">
                            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-navy-50 text-navy-500"><i data-lucide="calendar-x" class="h-5 w-5"></i></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-bold text-navy-950">{{ $first->isSameDay($last) ? $first->format('D, M j, Y') : $first->format('M j').' – '.$last->format('M j, Y') }}</p>
                                @if ($off->reason)
                                    <p class="truncate text-xs text-navy-500">{{ $off->reason }}</p>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('captain.availability.destroy', $off) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-lg p-2 text-red-700 hover:bg-red-50" aria-label="Remove these days off"><i data-lucide="x" class="h-4 w-4"></i></button>
                            </form>
                        </li>
                    @empty
                        <li class="py-6 text-sm text-navy-500">No days off marked. You can get offers on any day.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </x-captain.shell>
@endsection
