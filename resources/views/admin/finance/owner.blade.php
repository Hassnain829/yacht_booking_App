@extends('layouts.admin', ['title' => $owner->name.' · Ledger', 'active' => 'payouts'])

{{--
    Admin → Payouts → an owner's ledger (PLAN §7.6, 7.6; Admin\PayoutController@owner): their balances, statement (the
    same rows the owner sees), withdrawals and payout account, with pause / resume and manual adjustments (sensitive:
    a reason + the password, audit-logged, the owner emailed). CSV export of the statement.
--}}
@use('App\Enums\ConnectStatus')
@php
    $tz = config('app.display_timezone');
    $sensitiveErrors = $errors->getBag('sensitive');
    $dialogError = fn (string $dialog, string $field) => old('dialog') === $dialog ? $sensitiveErrors->first($field) : null;
    $reopen = fn (string $dialog) => old('dialog') === $dialog && $sensitiveErrors->any();
    $connect = $profile?->connect_status ?? ConnectStatus::None;
    $paused = (bool) $profile?->payouts_paused;
@endphp

@section('content')
    <x-admin.page-header :title="$owner->name" description="{{ $owner->email }} · owner ledger: every amount the owner earned, was charged or was paid, line by line." :back="['Payouts', route('admin.payouts.index', ['tab' => 'owners'])]">
        <x-slot:actions><x-button :href="route('admin.payouts.owner.export', $owner)" variant="outline" icon-left="download">Export CSV</x-button></x-slot:actions>
    </x-admin.page-header>

    @if ($paused)
        <div class="mt-6 flex gap-3 rounded-2xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200" role="status">
            <i data-lucide="circle-pause" class="h-5 w-5 shrink-0"></i>
            <p><strong class="font-bold">Payouts paused</strong>@if ($profile->payouts_paused_at) since {{ $profile->payouts_paused_at->setTimezone($tz)->format('M j, Y') }}@endif: {{ $profile->payouts_paused_reason }}</p>
        </div>
    @endif

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.stat label="Available" :value="money($balances['available'], 'always')" :note="$balances['in_progress'] > 0 ? money($balances['in_progress'], 'always').' being withdrawn' : ($balances['available'] < 0 ? 'Below zero: future earnings pay it back' : 'Can be withdrawn')" icon="wallet" tone="dark" />
        <x-admin.stat label="Pending" :value="money($balances['pending'], 'always')" :note="$balances['next_release'] ? 'Next release '.$balances['next_release']->setTimezone($tz)->format('M j, g:i A') : 'Released after each trip'" icon="hourglass" />
        <x-admin.stat label="On hold" :value="money($balances['on_hold'], 'always')" :note="$openComplaints ? $openComplaints.' open '.Str::plural('complaint', $openComplaints) : 'No open complaints'" icon="shield-alert" :tone="$balances['on_hold'] > 0 ? 'warning' : 'default'" />
        <x-admin.stat label="Paid out" :value="money($balances['paid'], 'always')" note="Sent to the owner so far" icon="badge-dollar-sign" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-6">
            <x-admin.card title="Statement" flush>
                @if ($statement->isEmpty())
                    <x-admin.empty-state icon="receipt-text" title="No entries yet" text="Each trip on their boats adds its earnings here once the guest has paid; refunds, deductions and withdrawals follow line by line." />
                @else
                    <x-admin.table min="min-w-[40rem]">
                        <x-slot:head><th scope="col">Date</th><th scope="col">Entry</th><th scope="col">Status</th><th scope="col" class="text-right">Amount</th></x-slot:head>
                        @foreach ($statement as $row)
                            <tr>
                                <td class="whitespace-nowrap">{{ $row->date->format('M j, Y') }}</td>
                                <td><span class="font-semibold text-navy-900">{{ $row->title }}</span>@if ($row->ref) <a href="{{ route('admin.bookings.show', $row->ref) }}" class="font-mono text-xs text-navy-400 hover:underline">{{ $row->ref }}</a>@endif<span class="block max-w-[28rem] break-words text-xs text-navy-500">{{ $row->detail }}</span></td>
                                <td class="whitespace-nowrap"><span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $row->status_class }}">{{ $row->status_label }}</span>@if ($row->available_at)<span class="block text-[11px] text-navy-400">Available {{ $row->available_at->format('M j') }}</span>@endif</td>
                                <td @class(['whitespace-nowrap text-right font-bold', 'text-red-600' => $row->amount_cents < 0, 'text-navy-950' => $row->amount_cents >= 0])>{{ $row->amount_cents < 0 ? '−'.money(-$row->amount_cents, 'always') : money($row->amount_cents, 'always') }}</td>
                            </tr>
                        @endforeach
                    </x-admin.table>
                @endif
            </x-admin.card>

            <x-admin.card title="Withdrawals" flush>
                @if ($payouts->isEmpty())
                    <x-admin.empty-state icon="wallet" title="No withdrawals yet" text="When the owner asks for their available balance, the request waits in Payouts → Requests for you." />
                @else
                    <x-admin.table min="min-w-[40rem]">
                        <x-slot:head><th scope="col">Requested</th><th scope="col">Withdrawal</th><th scope="col">Status</th><th scope="col">Method</th><th scope="col" class="text-right">Amount</th></x-slot:head>
                        @foreach ($payouts as $w)
                            <tr>
                                <td class="whitespace-nowrap">{{ $w->requested_at->setTimezone($tz)->format('M j, Y') }}</td>
                                <td><a href="{{ route('admin.payouts.index', ['tab' => $w->isOpen() ? 'requests' : 'history']) }}#payout-{{ $w->ulid }}" class="font-mono text-xs font-bold text-navy-950 hover:underline">{{ $w->reference }}</a></td>
                                <td><x-admin.pill :tone="$w->status->tone()">{{ $w->status->label() }}</x-admin.pill></td>
                                <td class="whitespace-nowrap">{{ $w->status === App\Enums\PayoutStatus::Paid ? $w->method->label() : '—' }}@if ($w->manual_reference)<span class="block text-[11px] text-navy-400">Ref {{ $w->manual_reference }}</span>@endif</td>
                                <td class="whitespace-nowrap text-right font-bold text-navy-950">{{ money($w->amount_cents, 'always') }}</td>
                            </tr>
                        @endforeach
                    </x-admin.table>
                @endif
            </x-admin.card>
        </div>

        <div class="min-w-0 space-y-6">
            <x-admin.card title="Payout account">
                <div class="flex flex-wrap items-center gap-2">
                    <x-admin.pill :tone="$connect->tone()">{{ $connect->label() }}</x-admin.pill>
                    @if ($paused)<x-admin.pill tone="danger">Payouts paused</x-admin.pill>@endif
                </div>
                @if ($profile?->payout_last4)
                    <p class="mt-3 break-words text-sm font-bold text-navy-950">{{ $profile->payout_bank_name ?? 'Bank account' }} <span class="whitespace-nowrap">•••• {{ $profile->payout_last4 }}</span></p>
                @endif
                <p class="mt-1 text-xs text-navy-500">
                    @if ($profile?->connected_at) Connected {{ $profile->connected_at->setTimezone($tz)->format('M j, Y') }} · @endif
                    @if ($profile?->connect_requirements_due) Stripe needs {{ $profile->connect_requirements_due }} more {{ Str::plural('detail', $profile->connect_requirements_due) }} · @endif
                    Commission {{ $profile?->commission_bp !== null ? App\Support\Money::percent($profile->commission_bp) : 'from Settings' }}
                </p>
            </x-admin.card>

            <x-admin.card title="Controls">
                <p class="text-sm text-navy-600">Each needs a written reason and is recorded in the audit log. The owner is emailed.</p>
                <div class="mt-4 flex flex-col gap-2">
                    @if ($paused)
                        <x-button variant="outline" data-open-modal="resume-modal" icon-left="circle-play">Resume payouts</x-button>
                    @else
                        <x-button variant="outline" data-open-modal="pause-modal" icon-left="circle-pause">Pause payouts</x-button>
                    @endif
                    <x-button variant="outline" data-open-modal="adjust-modal" icon-left="plus">Manual adjustment</x-button>
                </div>
            </x-admin.card>
        </div>
    </div>

    @push('modals')
        @if ($paused)
            <x-admin.modal id="resume-modal" title="Resume {{ $owner->name }}'s payouts" :open="$reopen('resume-modal')">
                <x-admin.sensitive-form id="resume-modal" :action="route('admin.payouts.pause')" submit="Resume payouts">
                    <input type="hidden" name="owner" value="{{ $owner->ulid }}">
                    <input type="hidden" name="paused" value="0">
                    <p class="text-sm text-navy-600">The owner can ask for withdrawals again, and waiting ones can be approved.</p>
                </x-admin.sensitive-form>
            </x-admin.modal>
        @else
            <x-admin.modal id="pause-modal" title="Pause {{ $owner->name }}'s payouts" :open="$reopen('pause-modal')">
                <x-admin.sensitive-form id="pause-modal" :action="route('admin.payouts.pause')" submit="Pause payouts" danger>
                    <input type="hidden" name="owner" value="{{ $owner->ulid }}">
                    <input type="hidden" name="paused" value="1">
                    <x-form.textarea name="note" id="pause-note" label="Message to the owner" rows="3" required minlength="10" maxlength="500" placeholder="Why are payouts paused?" :value="old('dialog') === 'pause-modal' ? old('note') : null" :error="$dialogError('pause-modal', 'note')" />
                </x-admin.sensitive-form>
            </x-admin.modal>
        @endif
        <x-admin.modal id="adjust-modal" title="Adjust {{ $owner->name }}'s balance" :open="$reopen('adjust-modal')">
            <x-admin.sensitive-form id="adjust-modal" :action="route('admin.payouts.adjust')" submit="Add adjustment">
                <input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
                <input type="hidden" name="owner" value="{{ $owner->ulid }}">
                <x-form.input name="amount" id="adjust-amount" label="Amount (USD, use - for a deduction)" required inputmode="decimal" maxlength="12" placeholder="-150.00" :value="old('dialog') === 'adjust-modal' ? old('amount') : null" hint="Available to the owner at once. A minus amount can take their balance below zero; their next earnings pay it back." :error="$dialogError('adjust-modal', 'amount')" />
                <x-form.input name="description" id="adjust-description" label="Line on the owner's statement" required maxlength="200" placeholder="e.g. Fuel refill paid by us on CYB-7K3P9Q" :value="old('dialog') === 'adjust-modal' ? old('description') : null" :error="$dialogError('adjust-modal', 'description')" />
            </x-admin.sensitive-form>
        </x-admin.modal>
    @endpush
@endsection
