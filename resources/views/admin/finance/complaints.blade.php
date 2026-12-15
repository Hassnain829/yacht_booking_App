@extends('layouts.admin', ['title' => 'Complaints', 'active' => 'complaints', 'page' => 'admin-complaints'])

{{--
    Admin → Complaints (PLAN §7.6, 7.4; Admin\ComplaintController): guests' reports — open ones (the queue, oldest
    first) and closed ones. Resolving is a sensitive action (a reason + the password, audit-logged): no action, a
    deduction from the owner (up to the trip's owner earnings), a refund to the guest (up to what is left of the
    payment), both, or reject. pages/admin-complaints.js shows only the amount fields the chosen outcome takes.
    D29 (8.4): each report says whose captain drove (`bookings.captain_source`); on a trip with our captain the owner
    deduction carries a warning (allowed — one report can be about the boat and the captain), and the team can take a
    deduction from our captain's pay for that trip instead.
--}}
@php
    $tz = config('app.display_timezone');
    $sensitiveErrors = $errors->getBag('sensitive');
    $dialogError = fn (string $dialog, string $field) => old('dialog') === $dialog ? $sensitiveErrors->first($field) : null;
    $reopen = fn (string $dialog) => old('dialog') === $dialog && $sensitiveErrors->any();
    $tabs = ['open' => ['Open', $counts['open'] ?: null], 'closed' => ['Closed', null]];
@endphp

@section('content')
    <x-admin.page-header title="Complaints" description="Guest reports about a trip (sent within {{ $windowHours }} hours after it). While a report is open, that trip's owner earnings are on hold." />

    <x-admin.guide class="mt-6" :steps="[
        'A guest reports a problem from their trip page within '.$windowHours.' hours after the trip. That trip’s owner earnings go on hold at once.',
        'The owner can answer from their dashboard. Read both sides and look at the guest’s photos.',
        'Resolve it: no action, a deduction from the owner, a refund to the guest, both, or reject. A problem with our own captain comes out of the captain’s pay, not the owner’s.',
        'Your message is emailed to the guest and the owner. The held earnings go back to pending and are released with the trip.',
    ]" />

    <nav class="no-scrollbar mt-6 flex gap-1 overflow-x-auto rounded-full bg-white p-1 text-xs font-bold shadow-xs ring-1 ring-navy-100 sm:inline-flex" aria-label="Show">
        @foreach ($tabs as $key => [$label, $badge])
            <a href="{{ route('admin.complaints.index', ['tab' => $key]) }}" @class(['inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-4 py-2', 'bg-navy-950 text-white' => $tab === $key, 'text-navy-500 hover:text-navy-950' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }}@if ($badge)<span class="rounded-full bg-brass-400 px-1.5 py-0.5 text-[10px] text-navy-950">{{ $badge }}</span>@endif
            </a>
        @endforeach
    </nav>

    <div class="mt-6 space-y-4">
        @forelse ($complaints as $c)
            @php
                $booking = $c->booking;
                $onHold = $held[$c->getKey()] ?? 0;
                $ourCaptain = $booking->captain_source === App\Enums\CaptainSource::Platform;
            @endphp
            <article id="complaint-{{ $c->ulid }}" class="scroll-mt-24 rounded-2xl bg-white p-5 shadow-xs ring-1 ring-navy-100 md:p-6">
                <div class="flex flex-wrap items-center gap-2">
                    <x-admin.pill :tone="$c->status->tone()">{{ $c->status->label() }}</x-admin.pill>
                    <span class="text-sm font-bold text-navy-950">{{ $c->category->label() }}</span>
                    <span class="text-xs text-navy-400">· <a href="{{ route('admin.bookings.show', $booking->reference) }}" class="font-mono hover:underline">{{ $booking->reference }}</a> · {{ $booking->boat?->title }} · {{ $c->owner ? 'owner '.$c->owner->name : 'house boat' }} · reported {{ $c->opened_at->setTimezone($tz)->format('M j, g:i A') }}</span>
                </div>
                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    <div class="min-w-0 rounded-xl bg-navy-50/70 p-4">
                        <p class="text-xs font-bold uppercase tracking-[0.15em] text-navy-400">Guest · {{ trim($booking->contact_first_name.' '.$booking->contact_last_name) }}@if ($c->photos->isNotEmpty()) · {{ $c->photos->count() }} {{ Str::plural('photo', $c->photos->count()) }}@endif</p>
                        <p class="mt-2 whitespace-pre-line break-words text-sm leading-relaxed text-navy-800">{{ $c->description }}</p>
                        @if ($c->photos->isNotEmpty())
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach ($c->photos as $photo)
                                    <a href="{{ route('files.show', $photo->uuid) }}" target="_blank" rel="noopener" class="block h-16 w-20 overflow-hidden rounded-lg ring-1 ring-navy-100 hover:ring-navy-300">
                                        <img src="{{ route('files.show', $photo->uuid) }}" alt="Photo {{ $loop->iteration }} from the guest" class="h-full w-full object-cover" loading="lazy">
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div class="min-w-0 rounded-xl p-4 ring-1 ring-navy-100">
                        <p class="flex flex-wrap items-center gap-2 text-sm text-navy-700"><i data-lucide="ship-wheel" class="h-4 w-4 text-brass-500"></i>
                            @if ($ourCaptain)
                                <span><span class="font-bold text-navy-950">Our captain</span> · {{ $booking->captain?->name ?? 'none assigned' }}</span>
                            @else
                                <span><span class="font-bold text-navy-950">The owner's own captain</span> drove this trip</span>
                            @endif
                        </p>
                        <p class="mt-4 text-xs font-bold uppercase tracking-[0.15em] text-navy-400">Owner's response</p>
                        @if (! $c->owner_id)
                            <p class="mt-2 text-sm text-navy-500">A house boat — no owner to respond.</p>
                        @else
                            <p class="mt-2 whitespace-pre-line break-words text-sm leading-relaxed text-navy-700">{{ $c->owner_response ?? 'No response yet.' }}</p>
                        @endif
                    </div>
                </div>
                @if ($c->isOpen())
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs font-semibold text-amber-800">{{ $c->owner_id ? money($onHold, 'always').' of owner earnings on hold.' : 'No owner earnings involved.' }}</p>
                        <x-button variant="dark" data-open-modal="resolve-{{ $c->ulid }}">Resolve</x-button>
                    </div>
                @else
                    <div class="mt-4 space-y-1 text-sm text-navy-600">
                        <p><span class="font-bold text-navy-950">{{ $c->resolution?->label() ?? 'Rejected' }}</span>
                            @if ($c->deduction_cents > 0) · {{ money($c->deduction_cents, 'always') }} deducted from the owner @endif
                            @if ($c->captain_deduction_cents > 0) · {{ money($c->captain_deduction_cents, 'always') }} deducted from our captain @endif
                            @if ($c->refund) · {{ money($c->refund->amount_cents, 'always') }} refunded ({{ $c->refund->status->label() }}) @endif
                            · {{ $c->resolved_at?->setTimezone($tz)->format('M j, Y') }}{{ $c->resolvedBy ? ' by '.$c->resolvedBy->name : '' }}</p>
                        <p class="whitespace-pre-line break-words text-navy-500">{{ $c->resolution_note }}</p>
                    </div>
                @endif
            </article>
        @empty
            <div class="rounded-2xl border-2 border-dashed border-navy-200 bg-white">
                <x-admin.empty-state :icon="$tab === 'open' ? 'circle-check' : 'archive'" :title="$tab === 'open' ? 'No open complaints' : 'No closed complaints yet'" text="Guests can report a problem from their trip page for {{ $windowHours }} hours after the trip." />
            </div>
        @endforelse
    </div>

    <x-admin.pagination :paginator="$complaints" />

    @push('modals')
        @foreach ($complaints->getCollection()->filter->isOpen() as $c)
            @php
                $dialog = 'resolve-'.$c->ulid;
                $limit = $limits[$c->getKey()] ?? ['deduction' => 0, 'refund' => 0, 'captain' => 0];
                $ourCaptain = $c->booking->captain_source === App\Enums\CaptainSource::Platform;
                $options = $c->owner_id ? $outcomes : array_diff_key($outcomes, array_flip(['deduction', 'deduction_and_refund']));
            @endphp
            <x-admin.modal :id="$dialog" title="Resolve complaint · {{ $c->booking->reference }}" :open="$reopen($dialog)">
                <x-admin.sensitive-form :id="$dialog" :action="route('admin.complaints.resolve', $c)" submit="Resolve" data-resolve-form>
                    <x-form.select name="outcome" :id="'outcome-'.$c->ulid" label="Outcome" required :options="$options" placeholder="Choose an outcome" :value="old('dialog') === $dialog ? old('outcome') : null" :error="$dialogError($dialog, 'outcome')" data-outcome />
                    @if ($c->owner_id)
                        <div data-outcome-field="deduction">
                            @if ($ourCaptain)
                                <p class="mb-3 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-xs leading-relaxed text-amber-900 ring-1 ring-amber-200"><i data-lucide="triangle-alert" class="h-4 w-4 shrink-0"></i>Our captain drove this trip. Deduct from the owner only for problems with the boat itself — a problem with the captain comes from our captain's pay below.</p>
                            @endif
                            <x-form.input name="deduction" :id="'deduction-'.$c->ulid" label="Deduct from the owner (USD)" inputmode="decimal" maxlength="10" placeholder="e.g. 150" :value="old('dialog') === $dialog ? old('deduction') : null" :hint="'Up to '.money($limit['deduction'], 'always').' (this trip\'s owner earnings).'" :error="$dialogError($dialog, 'deduction')" />
                        </div>
                    @endif
                    <div data-outcome-field="refund">
                        <x-form.input name="amount" :id="'refund-'.$c->ulid" label="Refund to the guest (USD)" inputmode="decimal" maxlength="10" placeholder="e.g. 100" :value="old('dialog') === $dialog ? old('amount') : null" :hint="'Up to '.money($limit['refund'], 'always').' (what is left of the payment). Sent to their card at once.'" :error="$dialogError($dialog, 'amount')" />
                    </div>
                    @if ($ourCaptain && $limit['captain'] > 0)
                        <x-form.input name="captain_deduction" :id="'captain-deduction-'.$c->ulid" label="Deduct from our captain's pay (USD, optional)" inputmode="decimal" maxlength="10" placeholder="Leave empty for none" :value="old('dialog') === $dialog ? old('captain_deduction') : null" :hint="'Up to '.money($limit['captain'], 'always').' ('.($c->booking->captain?->name ?? 'the captain').'\'s pay for this trip). Not taken when you reject the report.'" :error="$dialogError($dialog, 'captain_deduction')" />
                    @endif
                    <x-form.textarea name="note" :id="'note-'.$c->ulid" label="Message to the guest and the owner" rows="3" required minlength="10" maxlength="1000" placeholder="What did you decide, and why?" :value="old('dialog') === $dialog ? old('note') : null" :error="$dialogError($dialog, 'note')" />
                </x-admin.sensitive-form>
            </x-admin.modal>
        @endforeach
    @endpush
@endsection
