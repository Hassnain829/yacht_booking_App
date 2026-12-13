@extends('layouts.app', [
    'title' => 'My trips',
    'page' => 'captain',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

@section('content')
    <x-captain.shell active="trips" heading="My trips" :unread="$unread" intro="The trips you accepted or our team gave you. Open a trip for the harbor, the guest's name and our notes.">
        <nav class="mt-10 inline-flex gap-1 rounded-full bg-white p-1 text-xs font-bold shadow-xs ring-1 ring-navy-100" aria-label="Trip filter">
            @foreach (['upcoming' => 'Upcoming', 'past' => 'Past'] as $key => $label)
                <a href="{{ route('captain.trips.index', $key === 'upcoming' ? [] : ['tab' => $key]) }}" @class([
                    'rounded-full px-4 py-2',
                    'bg-navy-950 text-white' => $tab === $key,
                    'text-navy-500 hover:text-navy-950' => $tab !== $key,
                ]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="mt-6 space-y-4">
            @forelse ($trips as $trip)
                @include('captain.partials.trip-card')
            @empty
                <div class="rounded-[2rem] border-2 border-dashed border-navy-200 bg-white px-6 py-14 text-center">
                    <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-navy-50 text-navy-400"><i data-lucide="calendar-x" class="h-7 w-7"></i></span>
                    <h2 class="mt-4 font-display text-2xl text-navy-950">No {{ $tab }} trips</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm text-navy-500">{{ $tab === 'upcoming' ? 'Accept a trip offer, or wait for our team to give you one.' : 'Trips you drove show here.' }}</p>
                </div>
            @endforelse
        </div>
    </x-captain.shell>
@endsection
