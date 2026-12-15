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
    $first = strtok($message->name, ' ') ?: $message->name;
    $last = $message->replies->last();
    // 10.B.6: what to do next with this message.
    $next = match ($status) {
        App\Enums\ContactStatus::New, App\Enums\ContactStatus::Open => ['warning', 'reply', 'Reply to '.$first, 'Your reply is emailed from the business address with their message quoted under it, and the message moves to Replied.', 'Write a reply'],
        App\Enums\ContactStatus::Replied => ['success', 'mail-check', 'Replied'.($last?->sent_at ? ' '.$last->sent_at->diffForHumans() : ''), 'If they write back, it arrives in the business mailbox. Close the message when the conversation is done, or reply again here.', null],
        App\Enums\ContactStatus::Closed => ['muted', 'check', 'Closed', 'Nothing to do. Reopen it if they get in touch about it again.', null],
        App\Enums\ContactStatus::Spam => ['muted', 'ban', 'Marked as spam', 'Nothing can be sent to it. If it is a real message, use Not spam.', null],
    };
@endphp

@section('content')
    <x-admin.page-header :title="$message->subject()" :back="['Inbox', route('admin.inbox.index')]">
        <x-slot:actions><x-admin.pill :tone="$status->tone()">{{ $status->label() }}</x-admin.pill></x-slot:actions>
    </x-admin.page-header>

    <x-admin.next-step class="mt-6" :tone="$next[0]" :icon="$next[1]" :title="$next[2]" :action="$next[4]" href="#reply">{{ $next[3] }}</x-admin.next-step>

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-6">
            {{-- The conversation: the visitor's message, then each reply the team emailed (oldest first). --}}
            <x-admin.card title="Conversation">
                <ol class="space-y-6">
                    <li class="flex gap-3 sm:gap-4">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-navy-950 text-sm font-bold text-brass-300" aria-hidden="true">{{ mb_strtoupper(mb_substr($message->name, 0, 1)) }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-baseline gap-x-2 text-sm"><span class="font-bold text-navy-950">{{ $message->name }}</span><span class="text-xs text-navy-400">{{ $message->created_at->setTimezone($tz)->format('M j, Y · g:i A') }}@if ($message->source_page) · from {{ $message->source_page }}@endif</span></p>
                            <div class="mt-2 rounded-2xl rounded-tl-sm bg-navy-50 p-4">
                                <p class="whitespace-pre-line break-words text-sm leading-relaxed text-navy-800">{{ $message->message }}</p>
                            </div>
                        </div>
                    </li>
                    @foreach ($message->replies as $reply)
                        <li class="flex gap-3 sm:gap-4">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brass-400 text-navy-950" aria-hidden="true"><i data-lucide="reply" class="h-4 w-4"></i></span>
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-baseline gap-x-2 text-sm"><span class="font-bold text-navy-950">Reply · {{ $reply->author?->name ?? 'Our team' }}</span><span class="text-xs text-navy-400">Emailed {{ $reply->sent_at?->setTimezone($tz)->format('M j, Y · g:i A') }}</span></p>
                                <div class="mt-2 rounded-2xl rounded-tl-sm bg-brass-50 p-4 ring-1 ring-brass-100">
                                    <p class="whitespace-pre-line break-words text-sm leading-relaxed text-navy-800">{{ $reply->body }}</p>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </x-admin.card>

            @if ($status !== App\Enums\ContactStatus::Spam)
                <x-admin.card title="Reply by email" id="reply" class="scroll-mt-24">
                    <form method="POST" action="{{ route('admin.inbox.reply', $message) }}" data-guard>
                        @csrf
                        <input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
                        <x-form.textarea name="body" label="Your reply to {{ $message->email }}" rows="7" required maxlength="5000" data-counter placeholder="Hi {{ $first }}, thanks for reaching out…" />
                        <ul class="mt-3 space-y-1 text-xs text-navy-500">
                            <li class="flex gap-2"><i data-lucide="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-brass-500"></i>Plain text. Sent from the business email address; their message is quoted below your reply.</li>
                            <li class="flex gap-2"><i data-lucide="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-brass-500"></i>Answer what they asked, and add a link to a yacht or the booking page when it helps them book.</li>
                        </ul>
                        <x-button type="submit" variant="dark" icon-left="send" class="mt-4">Send reply</x-button>
                    </form>
                </x-admin.card>
            @endif
        </div>

        <div class="min-w-0 space-y-6">
            <x-admin.card title="Contact">
                <dl class="space-y-3 text-sm">
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Email</dt><dd class="break-all font-semibold text-navy-950"><a href="mailto:{{ $message->email }}" class="hover:underline">{{ $message->email }}</a></dd></div>
                    @if ($message->phone)<div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Phone</dt><dd class="font-semibold text-navy-950"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $message->phone) }}" class="hover:underline">{{ $message->phone }}</a></dd></div>@endif
                    @if ($message->preferred_date)<div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Preferred date</dt><dd class="font-semibold text-navy-950">{{ $message->preferred_date->format('l, M j, Y') }}</dd></div>@endif
                    @if ($message->guests_range)<div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Group</dt><dd class="font-semibold text-navy-950">{{ App\Services\ContactService::GUEST_RANGES[$message->guests_range] ?? $message->guests_range }}</dd></div>@endif
                    @if ($message->experience)<div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Interested in</dt><dd class="font-semibold text-navy-950">{{ $message->experience->name }}</dd></div>@endif
                </dl>
                @if ($message->preferred_date || $message->experience)
                    <a href="{{ route('yachts.index') }}" target="_blank" rel="noopener" class="mt-4 inline-flex items-center gap-1.5 text-sm font-bold text-brass-600 hover:text-brass-700">See the yachts on the website <i data-lucide="arrow-up-right" class="h-4 w-4"></i></a>
                @endif
            </x-admin.card>
            <x-admin.card title="Status">
                <p class="mb-3 text-xs leading-relaxed text-navy-500">New until you mark it open, Replied once you answer, Closed when it is done. Spam is kept apart and gets nothing.</p>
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
