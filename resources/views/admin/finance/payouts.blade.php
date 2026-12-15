@extends('layouts.admin', ['title' => 'Payouts', 'active' => 'payouts', 'page' => 'admin-payouts'])

{{--
    Admin → Payouts (PLAN §7.6, 7.5–7.6; Admin\PayoutController): owners' withdrawals and money (the Phase 1 demo is
    gone). Requests (oldest first): approve — a Stripe transfer, or a bank transfer the admin made (D26) — hold,
    reject, send again; History; Owners (balances, payout account, paused). Owner controls: pause / resume payouts and
    manual adjustments. Every action is sensitive (a reason + the password, audit-logged); pages/admin-payouts.js
    shows the bank transfer reference only when that method is chosen.
--}}
@use('App\Enums\ConnectStatus')
@use('App\Enums\PayoutStatus')
@php
    $tz = config('app.display_timezone');
    $sensitiveErrors = $errors->getBag('sensitive');
    $dialogError = fn (string $dialog, string $field) => old('dialog') === $dialog ? $sensitiveErrors->first($field) : null;
    $reopen = fn (string $dialog) => old('dialog') === $dialog && $sensitiveErrors->any();
    $tabs = ['requests' => ['Requests', $counts['requests'] ?: null], 'history' => ['History', null], 'owners' => ['Owners', null]];
    $select = 'rounded-xl border border-navy-200 bg-white px-3 py-2.5 text-sm text-navy-900 focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100';
    $open = $tab === 'requests' ? $records->getCollection() : collect();
@endphp

@section('content')
    <x-admin.page-header title="Payouts" description="Owner withdrawal requests. Earnings become available {{ $money['payout_delay_hours'] }} hours after a trip; the minimum withdrawal is {{ money($money['min_withdrawal_cents'], 'never') }}.">
        @if ($tab !== 'owners')
            <x-slot:actions><x-button :href="route('admin.payouts.export', array_filter(['tab' => $tab, 'q' => $q]))" variant="outline" icon-left="download">Export CSV</x-button></x-slot:actions>
        @endif
    </x-admin.page-header>

    <x-admin.guide class="mt-6" :steps="[
        'An owner’s earnings become available '.$money['payout_delay_hours'].' hours after a trip; they ask for a withdrawal from their Payouts page (at least '.money($money['min_withdrawal_cents'], 'never').').',
        'The amount is set aside at once, so it can’t be asked for twice. Check the items on the request: green is fine, amber needs a look, red stops the approval.',
        'Approve with a Stripe transfer to their payout account, or record a bank transfer you made. Hold it with a note if you need to check something, or reject it (the money goes back to their balance).',
        'Every decision needs a written reason, is recorded in the audit log, and the owner is emailed.',
    ]" />

    <nav class="no-scrollbar mt-6 flex gap-1 overflow-x-auto rounded-full bg-white p-1 text-xs font-bold shadow-xs ring-1 ring-navy-100 sm:inline-flex" aria-label="Show">
        @foreach ($tabs as $key => [$label, $badge])
            <a href="{{ route('admin.payouts.index', ['tab' => $key]) }}" @class(['inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-4 py-2', 'bg-navy-950 text-white' => $tab === $key, 'text-navy-500 hover:text-navy-950' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }}@if ($badge)<span class="rounded-full bg-brass-400 px-1.5 py-0.5 text-[10px] text-navy-950">{{ $badge }}</span>@endif
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('admin.payouts.index') }}" class="mt-4 flex flex-wrap items-end gap-3 rounded-2xl bg-white p-4 shadow-xs ring-1 ring-navy-100" role="search">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="relative min-w-[14rem] flex-1">
            <label for="filter-q" class="sr-only">Search</label>
            <i data-lucide="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-navy-400"></i>
            <input id="filter-q" name="q" type="search" maxlength="60" value="{{ $q }}" placeholder="{{ $tab === 'owners' ? 'Owner name or email' : 'PO-…, owner name or email' }}" class="{{ $select }} w-full pl-10">
        </div>
        <x-button type="submit" variant="dark">Search</x-button>
        @if ($q !== '')
            <a href="{{ route('admin.payouts.index', ['tab' => $tab]) }}" class="px-2 py-2.5 text-sm font-bold text-navy-500 hover:text-navy-950">Clear</a>
        @endif
    </form>

    @if ($tab === 'requests')
        <div class="mt-6 space-y-4">
            @forelse ($records as $w)
                @php
                    $payee = $w->payee;
                    $profile = $payee?->ownerProfile;
                    $available = $balances[$w->payee_id]['available'] ?? 0;
                    $openComplaints = $complaints[$w->payee_id] ?? 0;
                    // 10.B.6: what to check before approving — [passes, text, blocks approval].
                    $connectLabel = ($profile?->connect_status ?? ConnectStatus::None)->label();
                    $checks = [
                        [(bool) $profile?->canReceivePayouts(), $profile?->canReceivePayouts() ? 'Payout account active' : 'Payout account: '.$connectLabel.' — pay it by bank transfer', false],
                        [! $profile?->payouts_paused, $profile?->payouts_paused ? 'Payouts paused — resume them first' : 'Payouts not paused', true],
                        [$available >= 0, ($available >= 0 ? 'Not below zero' : 'Below zero').' · available balance '.money($available, 'always'), true],
                        [! $openComplaints, $openComplaints ? $openComplaints.' open '.Str::plural('complaint', $openComplaints).' (that trip’s earnings are already on hold)' : 'No open complaints', false],
                    ];
                    $blocked = collect($checks)->contains(fn ($check) => ! $check[0] && $check[2]);
                @endphp
                <article id="payout-{{ $w->ulid }}" class="scroll-mt-24 rounded-2xl bg-white p-5 shadow-xs ring-1 ring-navy-100">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-center">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-admin.pill :tone="$w->status->tone()">{{ $w->status->label() }}</x-admin.pill>
                                <span class="font-mono text-xs text-navy-400">{{ $w->reference }}</span>
                                <span class="text-xs text-navy-400">· requested {{ $w->requested_at->diffForHumans() }}</span>
                            </div>
                            <p class="mt-2 text-lg font-extrabold text-navy-950">{{ money($w->amount_cents, 'always') }} <span class="text-sm font-semibold text-navy-500">to @if ($payee)<a href="{{ route('admin.payouts.owner', $payee) }}" class="hover:underline">{{ $payee->name }}</a>@else a closed account @endif · {{ $w->destination ?? 'payout account' }}</span></p>
                            <ul class="mt-3 flex flex-wrap gap-1.5" aria-label="Before you approve">
                                @foreach ($checks as [$passes, $text, $blocks])
                                    <li @class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-bold', 'bg-emerald-50 text-emerald-800' => $passes, 'bg-red-50 text-red-700' => ! $passes && $blocks, 'bg-amber-50 text-amber-800' => ! $passes && ! $blocks])>
                                        <i data-lucide="{{ $passes ? 'check' : ($blocks ? 'circle-x' : 'triangle-alert') }}" class="h-3.5 w-3.5 shrink-0"></i>{{ $text }}
                                    </li>
                                @endforeach
                            </ul>
                            @if (in_array($w->status, [PayoutStatus::Requested, PayoutStatus::OnHold], true))
                                <p @class(['mt-2 text-xs font-semibold', 'text-red-700' => $blocked, 'text-emerald-700' => ! $blocked])>{{ $blocked ? 'Can’t be approved yet — fix the red item first, or reject it.' : 'Ready to approve.' }}</p>
                            @endif
                            @if ($w->status === PayoutStatus::Failed && $w->failure_reason)
                                <p class="mt-2 break-words rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">{{ $w->failure_reason }}</p>
                            @elseif ($w->status === PayoutStatus::Processing)
                                <p class="mt-2 rounded-lg bg-navy-50 px-3 py-2 text-xs text-navy-600">Stripe hasn't confirmed the transfer yet. It is sent again tonight with the same key (it is never paid twice), or use Send again.</p>
                            @endif
                            @if ($w->status === PayoutStatus::OnHold && $w->owner_note)
                                <p class="mt-2 break-words rounded-lg bg-navy-50 px-3 py-2 text-xs text-navy-600"><span class="font-bold">Note to the owner:</span> {{ $w->owner_note }}</p>
                            @endif
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @if (in_array($w->status, [PayoutStatus::Requested, PayoutStatus::Failed], true))
                                <x-button variant="outline" size="sm" data-open-modal="hold-{{ $w->ulid }}">Hold</x-button>
                            @endif
                            @if ($w->status !== PayoutStatus::Processing)
                                <button type="button" data-open-modal="reject-{{ $w->ulid }}" class="inline-flex items-center justify-center rounded-full border border-red-200 px-5 py-2.5 text-sm font-bold text-red-700 transition hover:border-red-600 hover:bg-red-600 hover:text-white">Reject</button>
                            @endif
                            @if (in_array($w->status, [PayoutStatus::Requested, PayoutStatus::OnHold], true))
                                <x-button size="sm" data-open-modal="approve-{{ $w->ulid }}" icon-left="check">Approve</x-button>
                            @else
                                <x-button size="sm" data-open-modal="retry-{{ $w->ulid }}" icon-left="send">Send again</x-button>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="rounded-2xl border-2 border-dashed border-navy-200 bg-white">
                    <x-admin.empty-state :icon="$q !== '' ? 'search-x' : 'wallet'" :title="$q !== '' ? 'No withdrawals match this search' : 'No withdrawals waiting'" text="Owners ask for a withdrawal from their Payouts page. Nothing is sent until you approve it." :clear="$q !== '' ? route('admin.payouts.index', ['tab' => $tab]) : null" />
                </div>
            @endforelse
        </div>
    @elseif ($tab === 'history')
        <x-admin.card flush class="mt-6">
            @if ($records->isEmpty())
                <x-admin.empty-state :icon="$q !== '' ? 'search-x' : 'history'" :title="$q !== '' ? 'No withdrawals match this search' : 'No paid or rejected withdrawals yet'" text="Withdrawals move here once they are paid or rejected." :clear="$q !== '' ? route('admin.payouts.index', ['tab' => $tab]) : null" />
            @else
                <x-admin.table>
                    <x-slot:head><th scope="col">Requested</th><th scope="col">Withdrawal</th><th scope="col">Owner</th><th scope="col">Status</th><th scope="col">Method</th><th scope="col">Decided</th><th scope="col" class="text-right">Amount</th></x-slot:head>
                    @foreach ($records as $w)
                        <tr id="payout-{{ $w->ulid }}" @if ($w->payee) data-href="{{ route('admin.payouts.owner', $w->payee) }}" @endif>
                            <td class="whitespace-nowrap">{{ $w->requested_at->setTimezone($tz)->format('M j, Y') }}</td>
                            <td class="font-mono text-xs font-bold text-navy-950">{{ $w->reference }}</td>
                            <td>@if ($w->payee)<a href="{{ route('admin.payouts.owner', $w->payee) }}" class="font-semibold text-navy-900 hover:underline">{{ $w->payee->name }}</a>@else — @endif</td>
                            <td><x-admin.pill :tone="$w->status->tone()">{{ $w->status->label() }}</x-admin.pill>@if ($w->owner_note)<span class="mt-1 block max-w-[16rem] break-words text-[11px] text-navy-500">{{ $w->owner_note }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ $w->status === PayoutStatus::Paid ? $w->method->label() : '—' }}@if ($w->manual_reference)<span class="block text-[11px] text-navy-400">Ref {{ $w->manual_reference }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ ($w->paid_at ?? $w->reviewed_at)?->setTimezone($tz)->format('M j, Y') ?? '—' }}<span class="block text-[11px] text-navy-400">{{ $w->reviewer?->name }}</span></td>
                            <td class="whitespace-nowrap text-right font-bold text-navy-950">{{ money($w->amount_cents, 'always') }}</td>
                        </tr>
                    @endforeach
                </x-admin.table>
            @endif
        </x-admin.card>
    @else
        <x-admin.card flush class="mt-6">
            @if ($records->isEmpty())
                <x-admin.empty-state :icon="$q !== '' ? 'search-x' : 'users'" :title="$q !== '' ? 'No owners match this search' : 'No boat owners yet'" text="Owners appear here when they start a listing from “List your boat”." :clear="$q !== '' ? route('admin.payouts.index', ['tab' => $tab]) : null" />
            @else
                <x-admin.table min="min-w-[52rem]">
                    <x-slot:head><th scope="col">Owner</th><th scope="col">Payout account</th><th scope="col" class="text-right">Pending</th><th scope="col" class="text-right">On hold</th><th scope="col" class="text-right">Available</th><th scope="col" class="text-right">Paid out</th><th scope="col"><span class="sr-only">Ledger</span></th></x-slot:head>
                    @foreach ($records as $owner)
                        @php
                            $b = $balances[$owner->getKey()] ?? ['pending' => 0, 'on_hold' => 0, 'available' => 0, 'paid' => 0, 'in_progress' => 0];
                            $connect = $owner->ownerProfile?->connect_status ?? ConnectStatus::None;
                        @endphp
                        <tr data-href="{{ route('admin.payouts.owner', $owner) }}">
                            <td><a href="{{ route('admin.payouts.owner', $owner) }}" class="font-bold text-navy-950 hover:underline">{{ $owner->name }}</a><span class="block text-xs text-navy-400">{{ $owner->email }}</span></td>
                            <td><x-admin.pill :tone="$connect->tone()">{{ $connect->label() }}</x-admin.pill>@if ($owner->ownerProfile?->payouts_paused) <x-admin.pill tone="danger">Paused</x-admin.pill>@endif</td>
                            <td class="whitespace-nowrap text-right">{{ money($b['pending'], 'always') }}</td>
                            <td class="whitespace-nowrap text-right">{{ money($b['on_hold'], 'always') }}</td>
                            <td @class(['whitespace-nowrap text-right font-bold', 'text-red-600' => $b['available'] < 0, 'text-navy-950' => $b['available'] >= 0])>{{ money($b['available'], 'always') }}@if ($b['in_progress'] > 0)<span class="block text-[11px] font-semibold text-navy-400">{{ money($b['in_progress'], 'always') }} being withdrawn</span>@endif</td>
                            <td class="whitespace-nowrap text-right">{{ money($b['paid'], 'always') }}</td>
                            <td class="text-right"><a href="{{ route('admin.payouts.owner', $owner) }}" class="text-sm font-bold text-brass-600 hover:text-brass-700">Ledger</a></td>
                        </tr>
                    @endforeach
                </x-admin.table>
            @endif
        </x-admin.card>
    @endif

    <x-admin.pagination :paginator="$records" />

    <x-admin.card title="Owner controls" class="mt-6">
        <p class="text-sm text-navy-600">Pause all payouts of an owner (for example while a dispute is open), or add a manual adjustment to their balance. Both need a written reason and are recorded in the audit log. The owner is emailed.</p>
        <div class="mt-4 flex flex-wrap gap-2">
            <x-button variant="outline" data-open-modal="pause-modal" icon-left="circle-pause">Pause an owner's payouts</x-button>
            <x-button variant="outline" data-open-modal="adjust-modal" icon-left="plus">Manual adjustment</x-button>
        </div>
    </x-admin.card>

    @push('modals')
        @foreach ($open as $w)
            @php
                $who = $w->payee?->name ?? 'a closed account';
                $stripeReady = (bool) $w->payee?->ownerProfile?->canReceivePayouts();
            @endphp
            @if (in_array($w->status, [PayoutStatus::Requested, PayoutStatus::OnHold], true))
                @php($dialog = 'approve-'.$w->ulid)
                <x-admin.modal :id="$dialog" title="Approve {{ money($w->amount_cents, 'always') }} to {{ $who }}" :open="$reopen($dialog)">
                    <x-admin.sensitive-form :id="$dialog" :action="route('admin.payouts.approve', $w)" submit="Approve and send" data-payout-method-form>
                        <x-form.select name="method" :id="'method-'.$w->ulid" label="How is it paid?" required :options="['stripe_connect' => 'Stripe transfer to '.($w->destination ?? 'their payout account'), 'manual' => 'I paid it by bank transfer']" :value="old('dialog') === $dialog ? old('method') : ($stripeReady ? 'stripe_connect' : 'manual')" :error="$dialogError($dialog, 'method')" :hint="$stripeReady ? 'A Stripe transfer is sent at once from your Stripe balance.' : 'The owner\'s Stripe payout account isn\'t active: pay by bank transfer, or hold it.'" data-payout-method />
                        <div data-method-field="manual">
                            <x-form.input name="manual_reference" :id="'reference-'.$w->ulid" label="Bank transfer reference" maxlength="100" placeholder="e.g. Wire 2026-12-14 #48213" :value="old('dialog') === $dialog ? old('manual_reference') : null" hint="Make the transfer first, then record its reference here." :error="$dialogError($dialog, 'manual_reference')" />
                        </div>
                    </x-admin.sensitive-form>
                </x-admin.modal>
            @endif
            @if (in_array($w->status, [PayoutStatus::Requested, PayoutStatus::Failed], true))
                @php($dialog = 'hold-'.$w->ulid)
                <x-admin.modal :id="$dialog" title="Put {{ $w->reference }} on hold" :open="$reopen($dialog)">
                    <x-admin.sensitive-form :id="$dialog" :action="route('admin.payouts.hold', $w)" submit="Hold withdrawal">
                        <x-form.textarea name="note" :id="'hold-note-'.$w->ulid" label="Message to the owner" rows="3" required minlength="10" maxlength="500" placeholder="What are you checking?" :value="old('dialog') === $dialog ? old('note') : null" :error="$dialogError($dialog, 'note')" />
                    </x-admin.sensitive-form>
                </x-admin.modal>
            @endif
            @if ($w->status !== PayoutStatus::Processing)
                @php($dialog = 'reject-'.$w->ulid)
                <x-admin.modal :id="$dialog" title="Reject {{ $w->reference }}" :open="$reopen($dialog)">
                    <x-admin.sensitive-form :id="$dialog" :action="route('admin.payouts.reject', $w)" submit="Reject withdrawal" danger>
                        <p class="text-sm text-navy-600">{{ money($w->amount_cents, 'always') }} goes back to the owner's available balance.</p>
                        <x-form.textarea name="note" :id="'reject-note-'.$w->ulid" label="Message to the owner" rows="3" required minlength="10" maxlength="500" placeholder="Why can't it be paid?" :value="old('dialog') === $dialog ? old('note') : null" :error="$dialogError($dialog, 'note')" />
                    </x-admin.sensitive-form>
                </x-admin.modal>
            @endif
            @if (in_array($w->status, [PayoutStatus::Failed, PayoutStatus::Processing], true))
                @php($dialog = 'retry-'.$w->ulid)
                <x-admin.modal :id="$dialog" title="Send {{ $w->reference }} again" :open="$reopen($dialog)">
                    <x-admin.sensitive-form :id="$dialog" :action="route('admin.payouts.retry', $w)" submit="Send again">
                        <p class="text-sm text-navy-600">{{ $w->status === PayoutStatus::Failed ? 'Stripe refused the last attempt, so nothing was sent. A new transfer is made.' : 'Stripe didn\'t answer the last attempt. It is sent again with the same key, so it is never paid twice.' }}</p>
                    </x-admin.sensitive-form>
                </x-admin.modal>
            @endif
        @endforeach

        <x-admin.modal id="pause-modal" title="Pause an owner's payouts" :open="$reopen('pause-modal')">
            <x-admin.sensitive-form id="pause-modal" :action="route('admin.payouts.pause')" submit="Pause payouts" danger>
                <input type="hidden" name="paused" value="1">
                <x-form.select name="owner" id="pause-owner" label="Owner" required :options="$ownerOptions" placeholder="Choose an owner" :value="old('dialog') === 'pause-modal' ? old('owner') : null" :error="$dialogError('pause-modal', 'owner')" />
                <x-form.textarea name="note" id="pause-note" label="Message to the owner" rows="3" required minlength="10" maxlength="500" placeholder="Why are payouts paused?" :value="old('dialog') === 'pause-modal' ? old('note') : null" :error="$dialogError('pause-modal', 'note')" />
            </x-admin.sensitive-form>
        </x-admin.modal>
        <x-admin.modal id="adjust-modal" title="Manual adjustment" :open="$reopen('adjust-modal')">
            <x-admin.sensitive-form id="adjust-modal" :action="route('admin.payouts.adjust')" submit="Add adjustment">
                <input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
                <x-form.select name="owner" id="adjust-owner" label="Owner" required :options="$ownerOptions" placeholder="Choose an owner" :value="old('dialog') === 'adjust-modal' ? old('owner') : null" :error="$dialogError('adjust-modal', 'owner')" />
                <x-form.input name="amount" id="adjust-amount" label="Amount (USD, use - for a deduction)" required inputmode="decimal" maxlength="12" placeholder="-150.00" :value="old('dialog') === 'adjust-modal' ? old('amount') : null" hint="Available to the owner at once. A minus amount can take their balance below zero; their next earnings pay it back." :error="$dialogError('adjust-modal', 'amount')" />
                <x-form.input name="description" id="adjust-description" label="Line on the owner's statement" required maxlength="200" placeholder="e.g. Fuel refill paid by us on CYB-7K3P9Q" :value="old('dialog') === 'adjust-modal' ? old('description') : null" :error="$dialogError('adjust-modal', 'description')" />
            </x-admin.sensitive-form>
        </x-admin.modal>
    @endpush
@endsection
