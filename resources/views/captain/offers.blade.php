@extends('layouts.app', [
    'title' => 'Trip offers',
    'page' => 'captain',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

@section('content')
    <x-captain.shell active="offers" heading="Trip offers" :unread="$unread" intro="Trips our team offered you. The first captain to accept gets the trip; the pay is what you earn for it (gratuity on top when the guest adds it).">
        <div class="mt-10 space-y-4">
            @forelse ($offers as $trip)
                @include('captain.partials.trip-card')
            @empty
                <div class="rounded-[2rem] border-2 border-dashed border-navy-200 bg-white px-6 py-14 text-center">
                    <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-navy-50 text-navy-400"><i data-lucide="inbox" class="h-7 w-7"></i></span>
                    <h2 class="mt-4 font-display text-2xl text-navy-950">No open offers</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm text-navy-500">New offers appear here, in the bell and in your email. Offers on days you marked off never reach you.</p>
                </div>
            @endforelse
        </div>
    </x-captain.shell>
@endsection
