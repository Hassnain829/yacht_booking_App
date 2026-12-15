@extends('layouts.admin', ['title' => $captain->name.' · Pay', 'active' => 'captains'])

{{--
    Admin → Captains → a captain → Pay (PLAN 8.4, D31; Admin\CaptainPayController): the owner ledger page's design.
    What we owe the captain, their statement (the same rows the captain sees) and the payments the team recorded.
    The team pays by bank transfer outside the site and records it here, or adjusts the balance — sensitive (a reason
    + the password, audit-logged, the captain emailed). We never store a captain's bank details.
--}}
@php
    $tz = config('app.display_timezone');
    $sensitiveErrors = $errors->getBag('sensitive');
    $dialogError = fn (string $dialog, string $field) => old('dialog') === $dialog ? $sensitiveErrors->first($field) : null;
    $reopen = fn (string $dialog) => old('dialog') === $dialog && $sensitiveErrors->any();
    $signed = fn (int $cents) => $cents < 0 ? '−'.money(-$cents, 'always') : money($cents, 'always');
@endphp

@section('content')
    <x-admin.page-header :title="$captain->name" description="{{ $captain->email }} · captain pay: every trip's pay and gratuity, deductions, adjustments and the payments we recorded." :back="['Captain', route('admin.captains.edit', $captain)]" />

    @if ($account === null)
        <div class="mt-6 flex gap-3 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200" role="status">
            <i data-lucide="triangle-alert" class="h-5 w-5 shrink-0"></i>
            <p>This captain has no login yet, so their pay isn't tracked here. Send an invite from the captain's page; trips they drive after that are paid here.</p>
        </div>
    @else
        <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-admin.stat label="Owed now" :value="$signed($balances['available'])" :note="$balances['available'] < 0 ? 'Below zero: their next trips pay it back' : 'Pay by bank transfer, then record it'" icon="wallet" tone="dark" />
            <x-admin.stat label="Pending" :value="money($balances['pending'], 'always')" :note="$balances['next_release'] ? 'Next release '.$balances['next_release']->setTimezone($tz)->format('M j, g:i A') : 'Released after each trip'" icon="hourglass" />
            <x-admin.stat label="On hold" :value="money($balances['on_hold'], 'always')" note="Trips with an open report" icon="shield-alert" :tone="$balances['on_hold'] > 0 ? 'warning' : 'default'" />
            <x-admin.stat label="Paid" :value="money($balances['paid'], 'always')" note="Recorded so far" icon="badge-dollar-sign" />
        </div>

        @if ($balances['available'] > 0)
            <x-admin.next-step class="mt-6" icon="banknote" :title="'You owe '.$captain->name.' '.money($balances['available'], 'always')" action="Record a payment" modal="pay-modal">Send it by bank transfer from the business account first, then record it here with the transfer’s reference. The captain is emailed.</x-admin.next-step>
        @else
            <x-admin.next-step class="mt-6" tone="success" icon="circle-check" title="Nothing owed right now">{{ $balances['pending'] > 0 ? money($balances['pending'], 'always').' becomes owed as their trips are released.' : 'New trips add their pay here once they have run.' }}</x-admin.next-step>
        @endif

        <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-6">
                <x-admin.card title="Statement" flush>
                    @if ($statement->isEmpty())
                        <x-admin.empty-state icon="receipt-text" title="No entries yet" text="A trip’s pay (and any gratuity) is added when the trip has run." />
                    @else
                        <x-admin.table min="min-w-[34rem]">
                            <x-slot:head><th scope="col">Date</th><th scope="col">Entry</th><th scope="col">Status</th><th scope="col" class="text-right">Amount</th></x-slot:head>
                            @foreach ($statement as $row)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $row->date->format('M j, Y') }}</td>
                                    <td><span class="font-semibold text-navy-900">{{ $row->title }}</span>@if ($row->ref) <a href="{{ route('admin.bookings.show', $row->ref) }}" class="font-mono text-xs text-navy-400 hover:underline">{{ $row->ref }}</a>@endif<span class="block max-w-[22rem] break-words text-xs text-navy-500">{{ $row->detail }}</span></td>
                                    <td class="whitespace-nowrap"><span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $row->status_class }}">{{ $row->status_label }}</span>@if ($row->available_at)<span class="block text-[11px] text-navy-400">Owed from {{ $row->available_at->format('M j') }}</span>@endif</td>
                                    <td @class(['whitespace-nowrap text-right font-bold', 'text-red-600' => $row->amount_cents < 0, 'text-navy-950' => $row->amount_cents >= 0])>{{ $signed($row->amount_cents) }}</td>
                                </tr>
                            @endforeach
                        </x-admin.table>
                    @endif
                </x-admin.card>

                <x-admin.card title="Payments recorded" flush>
                    @if ($payments->isEmpty())
                        <x-admin.empty-state icon="banknote" title="No payments recorded yet" text="Send the money by bank transfer, then record it here with “Record a payment”." />
                    @else
                        <x-admin.table min="min-w-[32rem]">
                            <x-slot:head><th scope="col">Paid</th><th scope="col">Payment</th><th scope="col">Bank reference</th><th scope="col" class="text-right">Amount</th></x-slot:head>
                            @foreach ($payments as $payment)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $payment->paid_at?->setTimezone($tz)->format('M j, Y') }}</td>
                                    <td><span class="font-mono text-xs font-bold text-navy-950">{{ $payment->reference }}</span>@if ($payment->reviewer)<span class="block text-[11px] text-navy-400">by {{ $payment->reviewer->name }}</span>@endif</td>
                                    <td class="break-words">{{ $payment->manual_reference ?? '—' }}</td>
                                    <td class="whitespace-nowrap text-right font-bold text-navy-950">{{ money($payment->amount_cents, 'always') }}</td>
                                </tr>
                            @endforeach
                        </x-admin.table>
                    @endif
                </x-admin.card>
            </div>

            <div class="min-w-0 space-y-6">
                <x-admin.card title="Pay this captain">
                    <p class="text-sm text-navy-600">Send the money by bank transfer from the business account first, then record it here with the transfer's reference. Each action needs a written reason, is recorded in the audit log, and the captain is emailed.</p>
                    <div class="mt-4 flex flex-col gap-2">
                        <x-button variant="dark" data-open-modal="pay-modal" icon-left="banknote">Record a payment</x-button>
                        <x-button variant="outline" data-open-modal="adjust-modal" icon-left="plus">Manual adjustment</x-button>
                    </div>
                </x-admin.card>
            </div>
        </div>
    @endif

    @if ($account !== null)
        @push('modals')
            <x-admin.modal id="pay-modal" title="Record a payment to {{ $captain->name }}" :open="$reopen('pay-modal')">
                <x-admin.sensitive-form id="pay-modal" :action="route('admin.captains.pay.store', $captain)" submit="Record payment">
                    <input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
                    <x-form.input name="amount" id="pay-amount" label="Amount sent (USD)" required inputmode="decimal" maxlength="12" placeholder="250.00" :value="old('dialog') === 'pay-modal' ? old('amount') : null" :hint="'Owed now: '.$signed($balances['available']).'. You can record up to that.'" :error="$dialogError('pay-modal', 'amount')" />
                    <x-form.input name="bank_reference" id="pay-reference" label="Bank transfer reference" required minlength="3" maxlength="80" placeholder="e.g. Chase wire 20261214-0042" :value="old('dialog') === 'pay-modal' ? old('bank_reference') : null" :error="$dialogError('pay-modal', 'bank_reference')" />
                </x-admin.sensitive-form>
            </x-admin.modal>
            <x-admin.modal id="adjust-modal" title="Adjust {{ $captain->name }}'s balance" :open="$reopen('adjust-modal')">
                <x-admin.sensitive-form id="adjust-modal" :action="route('admin.captains.pay.adjust', $captain)" submit="Add adjustment">
                    <input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
                    <x-form.input name="amount" id="adjust-amount" label="Amount (USD, use - for a deduction)" required inputmode="decimal" maxlength="12" placeholder="-50.00" :value="old('dialog') === 'adjust-modal' ? old('amount') : null" hint="Owed to the captain at once. A minus amount can take their balance below zero; their next trips pay it back." :error="$dialogError('adjust-modal', 'amount')" />
                    <x-form.input name="description" id="adjust-description" label="Line the captain sees" required maxlength="200" placeholder="e.g. Parking paid for CYB-7K3P9Q" :value="old('dialog') === 'adjust-modal' ? old('description') : null" :error="$dialogError('adjust-modal', 'description')" />
                </x-admin.sensitive-form>
            </x-admin.modal>
        @endpush
    @endif
@endsection
