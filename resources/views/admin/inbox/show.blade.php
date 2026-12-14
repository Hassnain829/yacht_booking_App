@extends('layouts.admin', ['title' => 'Message from '.$message->name, 'active' => 'inbox'])

{{--
    Admin → Inbox → a message (PLAN 9.1; Admin\InboxController@show): what the visitor sent (plain text), the replies
    the team emailed, the reply form (sent from the business address) and the status buttons. Opening it changes
    nothing (GET); "Mark as open" does.
--}}
@php
    $tz = config('app.display_timezone');
    $status = $message->status;
    $buttons = array_filter([
        $status === App\Enums\ContactStatus::New ? ['open', 'Mark as open', 'mail-open', 'outline'] : null,
        $status !== App\Enums\ContactStatus::Closed && $status !== App\Enums\ContactStatus::Spam ? ['closed', 'Close', 'check', 'outline'] : null,
        in_array($status, [App\Enums\ContactStatus::Closed, App\Enums\ContactStatus::Spam], true) ? ['open', $status === App\Enums\ContactStatus::Spam ? 'Not spam' : 'Reopen', 'rotate-ccw', 'outline'] : null,
        $status !== App\Enums\ContactStatus::Spam ? ['spam', 'Spam', 'ban', 'outline'] : null,
    ]);
@endphp

@section('content')
    <x-admin.page-header :title="$message->subject()" :back="['Inbox', route('admin.inbox.index')]">
        <x-slot:actions><x-admin.pill :tone="$status->tone()">{{ $status->label() }}</x-admin.pill></x-slot:actions>
    </x-admin.page-header>

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-6">
            <x-admin.card :title="$message->name">
                <p class="text-xs text-navy-400">{{ $message->created_at->setTimezone($tz)->format('M j, Y · g:i A') }}@if ($message->source_page) · from {{ $message->source_page }}@endif</p>
                <p class="mt-4 whitespace-pre-line break-words text-sm leading-relaxed text-navy-800">{{ $message->message }}</p>
            </x-admin.card>

            @foreach ($message->replies as $reply)
                <x-admin.card :title="'Reply · '.($reply->author?->name ?? 'Our team')">
                    <p class="text-xs text-navy-400">Emailed {{ $reply->sent_at?->setTimezone($tz)->format('M j, Y · g:i A') }}</p>
                    <p class="mt-4 whitespace-pre-line break-words text-sm leading-relaxed text-navy-800">{{ $reply->body }}</p>
                </x-admin.card>
            @endforeach

            @if ($status !== App\Enums\ContactStatus::Spam)
                <x-admin.card title="Reply by email">
                    <form method="POST" action="{{ route('admin.inbox.reply', $message) }}">
                        @csrf
                        <input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
                        <x-form.textarea name="body" label="Your reply to {{ $message->email }}" rows="7" required maxlength="5000" placeholder="Hi {{ strtok($message->name, ' ') }}, thanks for reaching out…" />
                        <p class="mt-2 text-xs text-navy-500">Plain text. Sent from the business email address; their message is quoted below your reply.</p>
                        <x-button type="submit" variant="dark" icon-left="send" class="mt-4">Send reply</x-button>
                    </form>
                </x-admin.card>
            @endif
        </div>

        <div class="min-w-0 space-y-6">
            <x-admin.card title="Contact">
                <dl class="space-y-3 text-sm">
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Email</dt><dd class="break-all font-semibold text-navy-950"><a href="mailto:{{ $message->email }}" class="hover:underline">{{ $message->email }}</a></dd></div>
                    @if ($message->phone)<div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Phone</dt><dd class="font-semibold text-navy-950">{{ $message->phone }}</dd></div>@endif
                    @if ($message->preferred_date)<div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Preferred date</dt><dd class="font-semibold text-navy-950">{{ $message->preferred_date->format('l, M j, Y') }}</dd></div>@endif
                    @if ($message->guests_range)<div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Group</dt><dd class="font-semibold text-navy-950">{{ App\Services\ContactService::GUEST_RANGES[$message->guests_range] ?? $message->guests_range }}</dd></div>@endif
                    @if ($message->experience)<div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Interested in</dt><dd class="font-semibold text-navy-950">{{ $message->experience->name }}</dd></div>@endif
                </dl>
            </x-admin.card>
            <x-admin.card title="Status">
                <div class="flex flex-col gap-2">
                    @foreach ($buttons as [$value, $label, $icon, $variant])
                        <form method="POST" action="{{ route('admin.inbox.status', $message) }}">
                            @csrf
                            <input type="hidden" name="status" value="{{ $value }}">
                            <x-button type="submit" :variant="$variant" :icon-left="$icon" class="w-full">{{ $label }}</x-button>
                        </form>
                    @endforeach
                </div>
            </x-admin.card>
        </div>
    </div>
@endsection
