@extends('layouts.admin', ['title' => 'Notifications', 'active' => 'dashboard'])

{{-- The admin's bell (PLAN §11, 9.3; Admin\NotificationController): team alerts mirrored from the business emails. --}}
@section('content')
    <x-admin.page-header title="Notifications" description="Team alerts — the same ones emailed to the business address.">
        @if ($unread)
            <x-slot:actions>
                <form method="POST" action="{{ route('admin.notifications.read') }}">
                    @csrf
                    <x-button type="submit" variant="outline" icon-left="check-check">Mark all as read</x-button>
                </form>
            </x-slot:actions>
        @endif
    </x-admin.page-header>

    <x-admin.card flush class="mt-6">
        <ul class="divide-y divide-navy-100">
            @forelse ($notifications as $note)
                @php
                    $url = is_string($note->data['url'] ?? null) && str_starts_with($note->data['url'], url('/')) ? $note->data['url'] : null;
                @endphp
                <li @class(['flex items-start gap-4 px-5 py-4', 'bg-brass-50/60' => $note->read_at === null])>
                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl {{ $note->read_at === null ? 'bg-navy-950 text-brass-300' : 'bg-navy-50 text-navy-400' }}"><i data-lucide="bell" class="h-4 w-4"></i></span>
                    <div class="min-w-0 flex-1">
                        <p class="break-words text-sm font-bold text-navy-950">{{ $note->data['title'] ?? 'Update' }}</p>
                        <p class="mt-0.5 break-words text-sm text-navy-600">{{ $note->data['body'] ?? '' }}</p>
                        <p class="mt-1 text-xs text-navy-400">{{ $note->created_at->timezone(config('app.display_timezone'))->format('M j, g:i A') }}</p>
                    </div>
                    @if ($url)
                        <a href="{{ $url }}" class="shrink-0 text-sm font-bold text-brass-600 hover:text-brass-700">Open</a>
                    @endif
                </li>
            @empty
                <li class="p-10 text-center text-sm text-navy-500">No notifications yet.</li>
            @endforelse
        </ul>
    </x-admin.card>

    <x-admin.pagination :paginator="$notifications" />
@endsection
