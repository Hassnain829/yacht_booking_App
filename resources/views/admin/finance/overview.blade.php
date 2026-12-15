@extends('layouts.admin', ['title' => 'Finance', 'active' => 'finance'])

{{--
    Admin → Finance (PLAN 7.6, D27; Admin\FinanceController): the platform's Stripe balance (Stripe's own answer) next
    to what is owed to owners (the ledger), what is the platform's to pay out now, this month's money, and "Pay out my
    share" to the business bank set in the Stripe Dashboard — two-factor login + the password + a reason, audit-logged.
--}}
@php
    $tz = config('app.display_timezone');
    $balance = $position['balance'];
    $owed = $position['owed'];
    $payable = $position['payable'];
    $sensitiveErrors = $errors->getBag('sensitive');
    $dialogError = fn (string $field) => old('dialog') === 'payout-modal' ? $sensitiveErrors->first($field) : null;
    $rows = [
        ['Pending', $owed['pending'], 'Trips not released yet (they are released after each trip).'],
        ['On hold', $owed['on_hold'], 'Trips with an open guest report.'],
        ['Available to owners and captains', $owed['available'], 'Owners can ask for it; captains are paid by bank transfer (Admin → Captains → Pay).'],
        ['Withdrawals being sent', $owed['in_progress'], 'Asked for and waiting for your approval or Stripe.'],
    ];
    $monthRows = [
        ['Collected from guests', $month['collected'], false],
        ['Refunded to guests', -$month['refunded'], false],
        ['Card fees (Stripe)', -$month['fees'], false],
        ['Owners\' share (after commission)', -$month['owners'], false],
        ['Captains\' pay and gratuity', -$month['captains'], false],
        ['Platform share', $month['platform'], true],
    ];
    $signed = fn (int $cents) => $cents < 0 ? '−'.money(-$cents, 'always') : money($cents, 'always');
@endphp

@section('content')
    <x-admin.page-header title="Finance" description="Your Stripe balance, what is owed to owners, and your own share. Owners are paid from Admin → Payouts; card payments are on Admin → Payments." />

    @if ($position['error'])
        <div class="mt-6 flex gap-3 rounded-2xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200" role="alert">
            <i data-lucide="circle-alert" class="h-5 w-5 shrink-0"></i>
            <p>{{ $position['error'] }}</p>
        </div>
    @endif

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <x-admin.stat label="In your Stripe balance" :value="$balance ? money($balance->totalCents(), 'always') : '—'" :note="$balance ? money($balance->availableCents, 'always').' available · '.money($balance->pendingCents, 'always').' pending' : 'Stripe could not be reached'" icon="landmark" />
        <x-admin.stat label="Owed to owners and captains" :value="money($owed['total'], 'always')" :note="$owed['accounts'].' '.Str::plural('account', $owed['accounts']).' · kept in Stripe until they are paid'" icon="hand-coins" />
        <x-admin.stat label="Yours to pay out now" :value="money($payable, 'always')" note="Available, beyond what owners and captains are owed" icon="wallet" tone="dark" />
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-3">
        @if (! $twoFactor)
            <p class="flex items-start gap-2 text-sm text-navy-600"><i data-lucide="lock" class="mt-0.5 h-4 w-4 shrink-0 text-brass-500"></i><span>Paying out your share needs two-factor login. <a href="{{ route('account.two-factor') }}" class="font-bold text-brass-600 hover:text-brass-700">Turn it on</a></span></p>
        @else
            <x-button variant="dark" icon-left="send" data-open-modal="payout-modal" :disabled="$payable < 100">Pay out my share</x-button>
            @if ($payable < 100)
                <p class="text-sm text-navy-500">Nothing to pay out yet: the available balance only covers what owners are owed (or is still pending).</p>
            @endif
        @endif
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-6">
            <x-admin.card title="What is owed to owners and captains">
                <ul class="divide-y divide-navy-100 text-sm">
                    @foreach ($rows as [$label, $cents, $note])
                        <li class="flex items-center justify-between gap-4 py-3 first:pt-0">
                            <span class="min-w-0"><span class="block font-semibold text-navy-900">{{ $label }}</span><span class="block text-xs text-navy-500">{{ $note }}</span></span>
                            <span class="whitespace-nowrap font-bold text-navy-950">{{ money($cents, 'always') }}</span>
                        </li>
                    @endforeach
                    <li class="flex items-center justify-between gap-4 pt-3">
                        <span class="font-extrabold text-navy-950">Total owed</span>
                        <span class="whitespace-nowrap text-lg font-extrabold text-navy-950">{{ money($owed['total'], 'always') }}</span>
                    </li>
                </ul>
                @if ($owed['owed_to_us'] > 0)
                    <p class="mt-4 rounded-xl bg-amber-50 p-3 text-xs text-amber-900 ring-1 ring-amber-200">Owners below zero owe you {{ money($owed['owed_to_us'], 'always') }} (a deduction after they were paid). Their next earnings pay it back.</p>
                @endif
            </x-admin.card>

            <x-admin.card title="{{ $month['label'] }}">
                <ul class="divide-y divide-navy-100 text-sm">
                    @foreach ($monthRows as [$label, $cents, $strong])
                        <li class="flex items-center justify-between gap-4 py-3 first:pt-0">
                            <span @class(['font-extrabold text-navy-950' => $strong, 'font-semibold text-navy-900' => ! $strong])>{{ $label }}</span>
                            <span @class(['whitespace-nowrap', 'text-lg font-extrabold text-navy-950' => $strong, 'font-bold text-navy-950' => ! $strong])>{{ $signed($cents) }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-4 text-xs leading-relaxed text-navy-500">Of the platform share: {{ money($month['commission'], 'always') }} commission on owner boats and {{ money($month['tax'], 'always') }} tax collected (to remit). Paid out to your bank this month: {{ money($month['paid_out'], 'always') }}. House boats, platform add-ons and captains are all yours.</p>
            </x-admin.card>
        </div>

        <div class="min-w-0 space-y-6">
            <x-admin.card title="How the money flows">
                <ol class="space-y-3 text-sm text-navy-600">
                    <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-navy-50 text-xs font-bold text-brass-700">1</span><span>Guests pay into your Stripe balance — owners' shares included.</span></li>
                    <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-navy-50 text-xs font-bold text-brass-700">2</span><span>An owner's share stays there until you approve their withdrawal (Payouts).</span></li>
                    <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-navy-50 text-xs font-bold text-brass-700">3</span><span>Your share goes to your business bank with "Pay out my share". Keep the Stripe payout schedule on <strong class="font-bold text-navy-900">manual</strong>.</span></li>
                    <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-navy-50 text-xs font-bold text-brass-700">4</span><span>The bank account is set in the Stripe Dashboard only — never on this site.</span></li>
                </ol>
            </x-admin.card>
        </div>
    </div>

    <x-admin.card title="Payouts to your bank" flush class="mt-6 scroll-mt-24" id="platform-payouts">
        @if ($payouts->isEmpty())
            <x-admin.empty-state icon="landmark" title="No payouts to your bank yet" text="When your share is available, “Pay out my share” sends it to the bank account set in your Stripe Dashboard." />
        @else
            <x-admin.table min="min-w-[36rem]">
                <x-slot:head><th scope="col">Sent</th><th scope="col">Status</th><th scope="col">Arrives</th><th scope="col">By</th><th scope="col" class="text-right">Amount</th></x-slot:head>
                @foreach ($payouts as $p)
                    <tr>
                        <td class="whitespace-nowrap">{{ $p->created_at->setTimezone($tz)->format('M j, Y g:i A') }}</td>
                        <td><x-admin.pill :tone="$p->status->tone()">{{ $p->status->label() }}</x-admin.pill>@if ($p->failure_reason)<span class="mt-1 block max-w-[18rem] break-words text-[11px] text-red-600">{{ $p->failure_reason }}</span>@endif</td>
                        <td class="whitespace-nowrap">{{ $p->arrival_date?->format('M j, Y') ?? '—' }}</td>
                        <td class="whitespace-nowrap">{{ $p->requester?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap text-right font-bold text-navy-950">{{ money($p->amount_cents, 'always') }}</td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>

    @if ($twoFactor)
        @push('modals')
            <x-admin.modal id="payout-modal" title="Pay out my share" :open="old('dialog') === 'payout-modal' && $sensitiveErrors->any()">
                <x-admin.sensitive-form id="payout-modal" :action="route('admin.finance.payout')" submit="Pay out">
                    <input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
                    <x-form.input name="amount" id="payout-amount" label="Amount (USD)" required inputmode="decimal" maxlength="12" :value="old('dialog') === 'payout-modal' ? old('amount') : App\Support\Money::input($payable)" :hint="'Up to '.money($payable, 'always').'. It goes to the bank account set in your Stripe Dashboard.'" :error="$dialogError('amount')" />
                </x-admin.sensitive-form>
            </x-admin.modal>
        @endpush
    @endif
@endsection
