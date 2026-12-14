@extends('layouts.app', [
    'title' => 'Notifications',
    'page' => 'owner',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

@section('content')
    <x-owner.shell active="notifications" heading="Notifications" intro="Bookings, listing reviews, payouts and messages from our team.">
        @if ($unread)
            <x-slot:actions>
                <form method="POST" action="{{ route('owner.notifications.read') }}">
                    @csrf
                    <x-button type="submit" variant="outline" size="sm" icon-left="check-check">Mark all as read</x-button>
                </form>
            </x-slot:actions>
        @endif

        <div class="mt-10 overflow-hidden rounded-[2rem] bg-white shadow-card ring-1 ring-navy-100">
            <ul class="divide-y divide-navy-100">
                @forelse ($notifications as $note)
                    @php
                        $url = is_string($note->data['url'] ?? null) && str_starts_with($note->data['url'], url('/')) ? $note->data['url'] : null;
                    @endphp
                    <li @class(['flex items-start gap-4 p-5 md:px-7', 'bg-brass-50/60' => $note->read_at === null])>
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-2xl {{ $note->read_at === null ? 'bg-navy-950 text-brass-300' : 'bg-navy-50 text-navy-400' }}"><i data-lucide="bell" class="h-4 w-4"></i></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-navy-950">{{ $note->data['title'] ?? 'Update' }}</p>
                            <p class="mt-0.5 text-sm text-navy-600">{{ $note->data['body'] ?? '' }}</p>
                            <p class="mt-1 text-xs text-navy-400">{{ $note->created_at->timezone(config('app.display_timezone'))->format('M j, g:i A') }}</p>
                        </div>
                        @if ($url)
                            <a href="{{ $url }}" class="shrink-0 text-sm font-bold text-brass-600 hover:text-brass-700">Open</a>
                        @endif
                    </li>
                @empty
                    <li class="px-6 py-14 text-center">
                        <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-navy-50 text-navy-400"><i data-lucide="bell" class="h-7 w-7"></i></span>
                        <p class="mt-4 font-display text-2xl text-navy-950">No notifications yet</p>
                        <p class="mt-2 text-sm text-navy-500">Bookings, listing reviews and payouts show here.</p>
                    </li>
                @endforelse
            </ul>
        </div>
        <div class="mt-6">{{ $notifications->links() }}</div>
    </x-owner.shell>
@endsection
