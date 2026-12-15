@extends('layouts.admin', ['title' => 'Inbox', 'active' => 'inbox'])

{{--
    Admin → Inbox (PLAN §12, 9.1–9.2; Admin\InboxController): contact form messages by status (spam kept apart) with
    search, and the confirmed newsletter subscribers with a CSV export. Open a message to read the thread and reply.
--}}
@php
    $tz = config('app.display_timezone');
    $tabs = ['new' => ['New', $counts['new'] ?: null], 'open' => ['Open', $counts['open'] ?: null], 'replied' => ['Replied', null], 'closed' => ['Closed', null], 'spam' => ['Spam', null], 'all' => ['All', null], 'subscribers' => ['Newsletter', $counts['subscribers'] ?: null]];
    $select = 'rounded-xl border border-navy-200 bg-white px-3 py-2.5 text-sm text-navy-900 focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100';
@endphp

@section('content')
    <x-admin.page-header title="Inbox" description="Messages from the contact form and the newsletter list. Replies are emailed from the business address.">
        @if ($tab === 'subscribers')
            <x-slot:actions><x-button :href="route('admin.inbox.subscribers.export')" variant="outline" icon-left="download">Export CSV</x-button></x-slot:actions>
        @endif
    </x-admin.page-header>

    <x-admin.guide class="mt-6" :steps="[
        'Messages from the website’s contact form arrive under New, and the business email gets a copy.',
        'Open one to read it and reply: your reply is emailed from the business address and the message moves to Replied.',
        'Close it when the conversation is done. Bots caught by the spam check go to Spam and get nothing.',
        'Newsletter lists the people who confirmed their email. Export CSV to send a newsletter from your mail tool.',
    ]" />

    <nav class="no-scrollbar mt-6 flex gap-1 overflow-x-auto rounded-full bg-white p-1 text-xs font-bold shadow-xs ring-1 ring-navy-100 sm:inline-flex" aria-label="Show">
        @foreach ($tabs as $key => [$label, $badge])
            <a href="{{ route('admin.inbox.index', ['tab' => $key]) }}" @class(['inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-4 py-2', 'bg-navy-950 text-white' => $tab === $key, 'text-navy-500 hover:text-navy-950' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }}@if ($badge)<span class="rounded-full bg-brass-400 px-1.5 py-0.5 text-[10px] text-navy-950">{{ $badge }}</span>@endif
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('admin.inbox.index') }}" class="mt-4 flex flex-wrap items-end gap-3 rounded-2xl bg-white p-4 shadow-xs ring-1 ring-navy-100" role="search">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="relative min-w-0 grow basis-full sm:basis-56">
            <label for="filter-q" class="sr-only">Search</label>
            <i data-lucide="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-navy-400"></i>
            <input id="filter-q" name="q" type="search" maxlength="60" value="{{ $q }}" placeholder="{{ $tab === 'subscribers' ? 'Email' : 'Name, email or words in the message' }}" class="{{ $select }} w-full pl-10">
        </div>
        <x-button type="submit" variant="dark">Search</x-button>
        @if ($q !== '')
            <a href="{{ route('admin.inbox.index', ['tab' => $tab]) }}" class="px-2 py-2.5 text-sm font-bold text-navy-500 hover:text-navy-950">Clear</a>
        @endif
    </form>

    <x-admin.card flush class="mt-6">
        @if ($records->isEmpty())
            @php
                [$emptyIcon, $emptyTitle, $emptyText] = match (true) {
                    $q !== '' => ['search-x', 'Nothing matches “'.$q.'”', 'Try a name, an email or fewer words.'],
                    $tab === 'subscribers' => ['mail', 'No subscribers yet', 'People join from the newsletter box in the website’s footer and confirm by email. Only confirmed addresses are listed.'],
                    $tab === 'new' => ['inbox', 'You’re all caught up', 'New messages from the contact form land here. You get an email for each one too.'],
                    $tab === 'spam' => ['ban', 'No spam', 'Messages caught by the spam check, or that you mark as spam, are kept here.'],
                    default => ['inbox', 'No messages here', 'Messages move between the tabs as you open, answer and close them.'],
                };
            @endphp
            <x-admin.empty-state :icon="$emptyIcon" :title="$emptyTitle" :text="$emptyText" :clear="$q !== '' ? route('admin.inbox.index', ['tab' => $tab]) : null" />
        @elseif ($tab === 'subscribers')
            <ul class="divide-y divide-navy-100">
                @foreach ($records as $s)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                        <span class="min-w-0 break-all text-sm font-semibold text-navy-950">{{ $s->email }}</span>
                        <span class="flex items-center gap-3">
                            <x-admin.pill :tone="$s->status->tone()">{{ $s->status->label() }}</x-admin.pill>
                            <span class="whitespace-nowrap text-xs text-navy-400">{{ ($s->confirmed_at ?? $s->created_at)->setTimezone($tz)->format('M j, Y') }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @else
            <ul class="divide-y divide-navy-100">
                @foreach ($records as $m)
                    <li>
                        <a href="{{ route('admin.inbox.show', $m) }}" @class(['flex flex-col gap-3 px-5 py-4 hover:bg-navy-50/60 sm:flex-row sm:items-center', 'bg-brass-50/40' => $m->status === App\Enums\ContactStatus::New])>
                            <span @class(['grid h-10 w-10 shrink-0 place-items-center rounded-full text-sm font-bold', 'bg-navy-950 text-brass-300' => $m->status !== App\Enums\ContactStatus::Spam, 'bg-navy-100 text-navy-400' => $m->status === App\Enums\ContactStatus::Spam])>{{ mb_strtoupper(mb_substr($m->name, 0, 1)) }}</span>
                            <span class="min-w-0 flex-1">
                                <span @class(['block truncate text-sm text-navy-950', 'font-extrabold' => $m->status === App\Enums\ContactStatus::New, 'font-semibold' => $m->status !== App\Enums\ContactStatus::New])>{{ $m->subject() }}</span>
                                <span class="mt-0.5 block truncate text-xs text-navy-500">{{ $m->name }} · {{ $m->email }}@if ($m->experience) · {{ $m->experience->name }}@endif @if ($m->guests_range) · {{ App\Services\ContactService::GUEST_RANGES[$m->guests_range] ?? $m->guests_range }}@endif</span>
                            </span>
                            <span class="flex items-center gap-3 sm:text-right">
                                <x-admin.pill :tone="$m->status->tone()">{{ $m->status->label() }}</x-admin.pill>
                                <span class="whitespace-nowrap text-xs text-navy-400">{{ $m->created_at->diffForHumans() }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-admin.card>

    <x-admin.pagination :paginator="$records" />
@endsection
