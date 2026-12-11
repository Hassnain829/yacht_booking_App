@extends('layouts.admin', ['title' => $boat->title ?: 'Listing review', 'active' => 'listings'])

{{-- One owner listing's review (6.4): everything the owner entered, the checklist, and — while it waits for review —
     Approve & publish / Request changes / Reject (sensitive: reason + password + audit log, ListingReviewService). --}}
@use('App\Enums\BoatStatus')
@use('App\Enums\CaptainSource')
@use('App\Support\Money')
@php
    $tz = config('app.display_timezone');
    $owner = $boat->owner;
    $insurance = $boat->insurance;
    $pending = $boat->status === BoatStatus::PendingReview;
    $problems = collect($checklist)->reject(fn ($item) => $item['ok'] || $item['step'] === 'review');
    $sensitiveErrors = $errors->getBag('sensitive');
    $dialogError = fn (string $dialog, string $field) => old('dialog') === $dialog ? $sensitiveErrors->first($field) : null;
    $reopen = fn (string $dialog) => old('dialog') === $dialog && $sensitiveErrors->any();
    $yn = fn ($value) => match ($value) { 'yes' => 'Yes', 'no' => 'No', default => '—' };
    $ownerQuestions = ['claims' => 'Claims over $50,000, 2+ losses or a total loss (3 years)', 'criminal' => 'Criminal convictions (10 years) or any felony', 'over_capacity' => 'Bookings over the USCG capacity plate', 'bankruptcy' => 'Bankruptcy (5 years)', 'business' => 'Rentals as a registered business', 'other_policy' => 'Commercial marine policy elsewhere'];
    $boatQuestions = ['customized' => 'Customized or modified', 'underlying' => 'Keeps an underlying policy', 'attachments' => 'Crafts or apparatus attached', 'seaworthy' => 'Seaworthy on all charters', 'racing' => 'Built for racing or experiments', 'special' => 'Special vessel class', 'captained' => 'Driven by a USCG captain'];
    $fixed = collect($boat->duration_prices ?? [])->map(fn ($cents, $hours) => $hours.' h: '.Money::format((int) $cents, 'never'))->implode(' · ');
    $markupBp = max(0, (int) ($boat->weekend_multiplier_bp ?? 10000) - 10000);
    $statusNote = match ($boat->status) {
        BoatStatus::ChangesRequested => ['amber', 'Sent back for changes', $boat->review_notes],
        BoatStatus::Rejected => ['red', 'Rejected', $boat->review_notes],
        BoatStatus::Draft => ['navy', 'The owner is still working on this draft', null],
        BoatStatus::Published => ['emerald', 'Approved and live', null],
        default => null,
    };
@endphp

@section('content')
    <x-admin.page-header :title="$boat->title ?: 'Untitled boat'" :description="trim(($owner?->first_name ?? '').' '.($owner?->last_name ?? '')).' · '.$boat->status->label()" :back="['Listing reviews', route('admin.listings.index')]">
        @if ($pending)
            <x-slot:actions>
                <x-button variant="outline" data-open-modal="listing-changes">Request changes</x-button>
                <button type="button" data-open-modal="listing-reject" class="inline-flex items-center justify-center gap-2 rounded-full border border-red-200 px-6 py-3 text-sm font-bold text-red-700 transition hover:border-red-600 hover:bg-red-600 hover:text-white">Reject</button>
                <x-button variant="primary" data-open-modal="listing-approve" icon-left="check">Approve</x-button>
            </x-slot:actions>
        @endif
    </x-admin.page-header>

    @if ($statusNote)
        <div @class([
            'mt-6 flex flex-col gap-1 rounded-2xl p-4 text-sm ring-1',
            'bg-amber-50 text-amber-900 ring-amber-200' => $statusNote[0] === 'amber',
            'bg-red-50 text-red-800 ring-red-200' => $statusNote[0] === 'red',
            'bg-navy-50 text-navy-700 ring-navy-100' => $statusNote[0] === 'navy',
            'bg-emerald-50 text-emerald-900 ring-emerald-200' => $statusNote[0] === 'emerald',
        ])>
            <p class="font-bold">{{ $statusNote[1] }}{{ $boat->reviewed_at && $statusNote[0] !== 'navy' ? ' · '.$boat->reviewed_at->setTimezone($tz)->format('M j, Y g:i A') : '' }}</p>
            @if ($statusNote[2])
                <p class="whitespace-pre-line">{{ $statusNote[2] }}</p>
            @endif
            @if ($boat->status === BoatStatus::Published)
                <p><a href="{{ route('yachts.show', $boat->slug) }}" class="font-bold underline" target="_blank" rel="noopener">See it on the site</a> · <a href="{{ route('admin.boats.edit', $boat) }}" class="font-bold underline">Manage it in Boats</a></p>
            @endif
        </div>
    @endif

    @if ($staged)
        <section class="mt-6 rounded-2xl bg-white p-5 shadow-xs ring-2 ring-amber-300 sm:p-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-extrabold text-navy-950">Changes waiting for review</h2>
                    <p class="mt-1 text-sm text-navy-500">{{ $boat->changes_submitted_at ? 'Sent '.$boat->changes_submitted_at->setTimezone($tz)->format('M j, Y g:i A').'. ' : 'Not sent by the owner yet. ' }}Guests see the current details until you approve.</p>
                </div>
                @if ($boat->changes_submitted_at)
                    <div class="flex flex-wrap gap-2">
                        <button type="button" data-open-modal="edits-decline" class="inline-flex items-center justify-center gap-2 rounded-full border border-red-200 px-5 py-2.5 text-sm font-bold text-red-700 transition hover:border-red-600 hover:bg-red-600 hover:text-white">Decline</button>
                        <x-button variant="primary" size="sm" data-open-modal="edits-approve" icon-left="check">Approve changes</x-button>
                    </div>
                @endif
            </div>
            <div class="mt-5 space-y-5">
                @foreach ($staged as $change)
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-navy-400">{{ $change['label'] }}</p>
                        <div class="no-scrollbar relative mt-2 overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="text-[11px] uppercase tracking-wider text-navy-400"><tr><th scope="col" class="pb-1 font-bold">Field</th><th scope="col" class="pb-1 font-bold">Now</th><th scope="col" class="pb-1 font-bold">Asked for</th></tr></thead>
                                <tbody class="divide-y divide-navy-100">
                                    @forelse ($change['rows'] as [$field, $now, $asked])
                                        <tr><td class="py-2 pr-3 text-navy-500">{{ $field }}</td><td class="py-2 pr-3 text-navy-700">{{ $now !== '' ? $now : '—' }}</td><td class="py-2 font-semibold text-navy-950">{{ $asked !== '' ? $asked : '—' }}</td></tr>
                                    @empty
                                        <tr><td colspan="3" class="py-2 text-navy-500">Saved again with the same values.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if ($change['file'])
                            <a href="{{ route('files.show', $change['file']) }}" target="_blank" rel="noopener" class="mt-2 inline-flex items-center gap-2 text-sm font-bold text-brass-600 hover:text-brass-700"><i data-lucide="file-check" class="h-4 w-4"></i>Open the new certificate</a>
                        @endif
                        @if (! empty($change['photos']))
                            @foreach ([['added', 'New photos', 'ring-emerald-400'], ['removed', 'To remove', 'ring-red-400'], ['cover', 'New cover', 'ring-brass-400']] as [$key, $heading, $ring])
                                @php($list = $key === 'cover' ? array_filter([$change['photos']['cover']]) : $change['photos'][$key])
                                @if ($list)
                                    <p class="mt-3 text-xs font-bold text-navy-500">{{ $heading }}</p>
                                    <div class="mt-1.5 grid grid-cols-3 gap-2 sm:grid-cols-6">
                                        @foreach ($list as $photo)
                                            <a href="{{ $photo->url() }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg ring-2 {{ $ring }}">
                                                <img src="{{ $photo->url('thumb') }}" alt="{{ $heading }}" class="aspect-[4/3] w-full object-cover @if ($key === 'removed') opacity-60 @endif" loading="lazy">
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            @endforeach
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="mt-8 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-6">
            <x-admin.card title="Photos">
                @if ($boat->photos->isNotEmpty())
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($boat->photos as $i => $photo)
                            <a href="{{ $photo->url() }}" target="_blank" rel="noopener" class="relative block overflow-hidden rounded-xl">
                                <img src="{{ $photo->url('card') }}" alt="Photo {{ $i + 1 }}" loading="lazy" class="aspect-[4/3] w-full object-cover">
                                @if ($i === 0)
                                    <span class="absolute left-2 top-2 rounded-md bg-brass-400 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-navy-950">Cover</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm text-navy-500">No photos yet.</p>
                @endif
            </x-admin.card>

            <x-admin.card title="Listing text">
                <p class="font-display text-xl text-navy-950">{{ $boat->title ?: '—' }}</p>
                <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-navy-600">{{ $boat->description ?: '—' }}</p>
            </x-admin.card>

            <x-admin.card title="Specifications & location">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    @foreach ([
                        'Year' => $boat->year, 'Make & model' => trim($boat->make.' '.$boat->model), 'Type' => $boat->type ? ucfirst($boat->type->value) : null, 'Category' => $boat->category,
                        'Length' => $boat->length_ft ? $boat->length_ft.' ft' : null, 'Passengers' => $boat->max_guests, 'Registration / HIN' => $boat->registration_no,
                        'Engines' => $boat->engine_count !== null ? $boat->engine_count.($boat->horsepower ? ' · '.$boat->horsepower.' hp' : '').($boat->engine_type ? ' · '.$boat->engine_type : '') : null,
                        'Cabins' => collect([$boat->staterooms !== null ? $boat->staterooms.' staterooms' : null, $boat->sleeps !== null ? 'sleeps '.$boat->sleeps : null, $boat->beds !== null ? $boat->beds.' beds' : null])->filter()->implode(' · '),
                        'Location type' => $boat->location_type,
                        'Harbor or marina' => $boat->harbor?->name ?? $boat->marina_name,
                        'Slip / dock' => collect([$boat->slip_number, $boat->dock_pier])->filter()->implode(' · '),
                        'Address' => $boat->harbor ? null : collect([$boat->street, $boat->city, trim($boat->state.' '.$boat->zip)])->filter()->implode(', '),
                        'Cancellation policy' => $boat->cancellationPolicy?->name,
                    ] as $label => $value)
                        <div class="flex justify-between gap-4 border-b border-navy-100 pb-2"><dt class="text-navy-500">{{ $label }}</dt><dd class="text-right font-semibold text-navy-950">{{ filled($value) ? $value : '—' }}</dd></div>
                    @endforeach
                </dl>
            </x-admin.card>

            <x-admin.card title="Rules & features">
                <p class="text-sm text-navy-500">Not allowed on board</p>
                <p class="mt-1 text-sm font-semibold text-navy-950">{{ $notAllowed ? implode(', ', $notAllowed) : 'Nothing listed' }}</p>
                @foreach ($amenities as $group => $names)
                    <p class="mt-4 text-sm text-navy-500">{{ $group }}</p>
                    <p class="mt-1 text-sm font-semibold text-navy-950">{{ implode(', ', $names) }}</p>
                @endforeach
            </x-admin.card>

            <x-admin.card title="Availability & booking">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    @foreach ($days as $day)
                        <div class="flex justify-between gap-4 border-b border-navy-100 pb-2"><dt class="text-navy-500">{{ $day['name'] }}</dt><dd class="text-right font-semibold text-navy-950">{{ $day['times'] }}</dd></div>
                    @endforeach
                    <div class="flex justify-between gap-4 border-b border-navy-100 pb-2"><dt class="text-navy-500">Advance notice</dt><dd class="text-right font-semibold text-navy-950">{{ $advance ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4 border-b border-navy-100 pb-2"><dt class="text-navy-500">Several trips a day</dt><dd class="text-right font-semibold text-navy-950">{{ $boat->allow_multiple_bookings ? 'Yes · '.($buffer ?? '—').' between' : 'No' }}</dd></div>
                    <div class="flex justify-between gap-4 border-b border-navy-100 pb-2"><dt class="text-navy-500">Captain</dt><dd class="text-right font-semibold text-navy-950">{{ $boat->captain_source === CaptainSource::Owner ? "Owner's own USCG captain" : 'Our captain network' }}</dd></div>
                    <div class="flex justify-between gap-4 border-b border-navy-100 pb-2"><dt class="text-navy-500">Fishing charter</dt><dd class="text-right font-semibold text-navy-950">{{ $boat->fishing_charter ? 'Yes' : 'No' }}</dd></div>
                    <div class="flex justify-between gap-4 border-b border-navy-100 pb-2"><dt class="text-navy-500">Trip lengths</dt><dd class="text-right font-semibold text-navy-950">{{ $boat->durations ? implode(', ', $boat->durations).' hours' : '—' }}</dd></div>
                    <div class="flex justify-between gap-4 border-b border-navy-100 pb-2"><dt class="text-navy-500">Fuel</dt><dd class="text-right font-semibold text-navy-950">{{ match ($boat->fuel_policy) { 'owner' => 'Owner pays (in the price)', 'renter' => 'Renter pays after the trip', default => '—' } }}</dd></div>
                </dl>
            </x-admin.card>

            <x-admin.card title="Insurance">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    @foreach ([
                        'Type' => match ($insurance?->insurance_type) { 'commercial' => 'Commercial charter', 'recreational' => 'Recreational (owner\'s policy until Buoy)', default => null },
                        'Carrier' => $insurance?->carrier,
                        'Policy number' => $insurance?->policy_number,
                        'Expires' => $insurance?->expires_on?->format('M j, Y'),
                        'Liability' => $insurance?->liability_limit,
                        'Certified by the owner' => $insurance?->certified_at?->setTimezone($tz)->format('M j, Y g:i A'),
                        'Boat value' => $insurance?->boat_value_cents ? Money::format((int) $insurance->boat_value_cents, 'never') : null,
                    ] as $label => $value)
                        <div class="flex justify-between gap-4 border-b border-navy-100 pb-2"><dt class="text-navy-500">{{ $label }}</dt><dd class="text-right font-semibold text-navy-950">{{ filled($value) ? $value : '—' }}</dd></div>
                    @endforeach
                </dl>
                <div class="mt-5">
                    @if ($insurance?->certificate)
                        <a href="{{ route('files.show', $insurance->certificate) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-full border border-navy-200 px-4 py-2 text-sm font-bold text-navy-900 hover:border-navy-950"><i data-lucide="file-check" class="h-4 w-4 text-emerald-600"></i>Open the certificate <span class="font-normal text-navy-500">({{ Str::limit($insurance->certificate->original_name, 40) }})</span></a>
                    @else
                        <p class="text-sm font-semibold text-red-700">No certificate uploaded.</p>
                    @endif
                </div>
                @if ($insurance?->owner_answers || $insurance?->boat_answers)
                    <div class="mt-6 grid gap-6 sm:grid-cols-2">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-navy-400">About the owner</p>
                            <dl class="mt-2 space-y-1.5 text-sm">
                                <div class="flex justify-between gap-3"><dt class="text-navy-500">Years renting boats</dt><dd class="font-semibold text-navy-950">{{ $insurance->owner_answers['years'] ?? '—' }}</dd></div>
                                @if (! empty($insurance->owner_answers['company']))
                                    <div class="flex justify-between gap-3"><dt class="text-navy-500">Company</dt><dd class="text-right font-semibold text-navy-950">{{ $insurance->owner_answers['company'] }}</dd></div>
                                @endif
                                @foreach ($ownerQuestions as $key => $label)
                                    <div class="flex justify-between gap-3"><dt class="text-navy-500">{{ $label }}</dt><dd @class(['shrink-0 font-semibold', 'text-red-700' => ($insurance->owner_answers[$key] ?? null) === 'yes' && $key !== 'business', 'text-navy-950' => ! (($insurance->owner_answers[$key] ?? null) === 'yes' && $key !== 'business')])>{{ $yn($insurance->owner_answers[$key] ?? null) }}</dd></div>
                                @endforeach
                            </dl>
                        </div>
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-navy-400">About the boat</p>
                            <dl class="mt-2 space-y-1.5 text-sm">
                                @foreach ($boatQuestions as $key => $label)
                                    <div class="flex justify-between gap-3"><dt class="text-navy-500">{{ $label }}</dt><dd class="shrink-0 font-semibold text-navy-950">{{ $yn($insurance->boat_answers[$key] ?? null) }}</dd></div>
                                @endforeach
                            </dl>
                        </div>
                    </div>
                @endif
            </x-admin.card>
        </div>

        <div class="min-w-0 space-y-6">
            <x-admin.card title="Review checklist">
                <ul class="space-y-3">
                    @foreach ($checklist as $item)
                        <li class="flex items-start gap-3"><span @class(['mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full', 'bg-emerald-600 text-white' => $item['ok'], 'bg-red-100 text-red-600' => ! $item['ok']])><i data-lucide="{{ $item['ok'] ? 'check' : 'x' }}" class="h-3 w-3"></i></span><span class="min-w-0 text-sm"><span class="font-semibold text-navy-900">{{ $item['label'] }}</span><span class="block break-words text-xs text-navy-500">{{ $item['detail'] }}</span></span></li>
                    @endforeach
                    <li class="flex items-start gap-3"><span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full bg-emerald-600 text-white"><i data-lucide="check" class="h-3 w-3"></i></span><span class="text-sm"><span class="font-semibold text-navy-900">Captained</span><span class="block text-xs text-navy-500">Every trip has a USCG-licensed captain</span></span></li>
                </ul>
            </x-admin.card>

            <x-admin.card title="Owner's pricing">
                @if ($boat->hourly_rate_cents)
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-navy-500">Hourly</dt><dd class="font-bold text-navy-950">{{ money($boat->hourly_rate_cents, 'never') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-navy-500">Weekend markup</dt><dd class="font-semibold text-navy-950">{{ $markupBp ? '+'.Money::percent($markupBp) : 'None' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-navy-500">Minimum</dt><dd class="font-semibold text-navy-950">{{ $boat->min_hours }} hours</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-navy-500">Fuel & cleaning</dt><dd class="font-semibold text-navy-950">{{ money((int) $boat->cleaning_fee_cents, 'never') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-navy-500">Fixed prices</dt><dd class="text-right font-semibold text-navy-950">{{ $fixed ?: 'None' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-navy-500">Commission</dt><dd class="font-semibold text-navy-950">{{ Money::percent($ownerCommissionBp ?? $commissionBp) }}{{ $ownerCommissionBp === null ? ' (default)' : '' }}</dd></div>
                    </dl>
                @else
                    <p class="text-sm text-navy-500">Not set yet.</p>
                @endif
            </x-admin.card>

            <x-admin.card title="Owner">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-navy-500">Name</dt><dd class="text-right font-semibold text-navy-950">{{ trim(($owner?->first_name ?? '').' '.($owner?->last_name ?? '')) ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-navy-500">Email</dt><dd class="min-w-0 break-all text-right font-semibold text-navy-950">{{ $owner?->email ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-navy-500">Phone</dt><dd class="text-right font-semibold text-navy-950">{{ $owner?->phone ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-navy-500">Submitted</dt><dd class="text-right font-semibold text-navy-950">{{ $boat->submitted_at?->setTimezone($tz)->format('M j, Y g:i A') ?? '—' }}</dd></div>
                </dl>
            </x-admin.card>

            <x-admin.card title="History">
                @forelse ($history as $entry)
                    <div class="border-b border-navy-100 py-2.5 text-sm first:pt-0 last:border-0 last:pb-0">
                        <p class="font-semibold text-navy-900">{{ Str::of($entry->action)->after('.')->replace('_', ' ')->ucfirst() }}</p>
                        <p class="text-xs text-navy-500">{{ $entry->created_at->setTimezone($tz)->format('M j, Y g:i A') }} · {{ $entry->actor ? trim($entry->actor->first_name.' '.$entry->actor->last_name) : 'System' }}</p>
                        @if ($entry->reason)
                            <p class="mt-1 text-xs text-navy-600">{{ $entry->reason }}</p>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-navy-500">Nothing yet.</p>
                @endforelse
            </x-admin.card>
        </div>
    </div>

    @if ($staged && $boat->changes_submitted_at)
        @push('modals')
            <x-admin.modal id="edits-approve" title="Approve the changes" :open="$reopen('edits-approve')">
                <x-admin.sensitive-form id="edits-approve" :action="route('admin.listings.edits.approve', $boat)" submit="Approve changes">
                    <p class="text-sm text-navy-600">The owner's changes go live at once{{ collect($staged)->pluck('step')->intersect(['policy', 'certificate'])->isNotEmpty() ? ', the new insurance is marked checked and bookings turn back on if they were off for an expired policy' : '' }}. The owner gets an email.</p>
                </x-admin.sensitive-form>
            </x-admin.modal>
            <x-admin.modal id="edits-decline" title="Decline the changes" :open="$reopen('edits-decline')">
                <x-admin.sensitive-form id="edits-decline" :action="route('admin.listings.edits.decline', $boat)" submit="Decline changes" danger>
                    <x-form.textarea name="note" id="edits-decline-note" label="Why (sent to the owner)" rows="4" required maxlength="2000" :value="old('dialog') === 'edits-decline' ? old('note') : null" :error="$dialogError('edits-decline', 'note')" />
                </x-admin.sensitive-form>
            </x-admin.modal>
        @endpush
    @endif

    @if ($pending)
        @push('modals')
            <x-admin.modal id="listing-approve" title="Approve and publish" wide :open="$reopen('listing-approve')">
                <x-admin.sensitive-form id="listing-approve" :action="route('admin.listings.approve', $boat)" submit="Approve and publish">
                    @if ($problems->isNotEmpty())
                        <div class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200">
                            <p class="font-bold">Not ready yet:</p>
                            <ul class="mt-1 list-disc pl-5">
                                @foreach ($problems as $item)
                                    <li>{{ $item['label'] }}: {{ $item['detail'] }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.input name="hourly_rate" id="approve-hourly" label="Hourly rate (USD)" :value="old('hourly_rate', Money::input($boat->hourly_rate_cents))" required inputmode="decimal" maxlength="10" hint="The owner asked for this. Change it if you agreed something else." :error="$dialogError('listing-approve', 'hourly_rate')" />
                        <x-form.input name="captain_rate" id="approve-captain" label="Captain rate per hour (USD)" :value="old('captain_rate', $boat->captain_rate_cents ? Money::input($boat->captain_rate_cents) : '')" required inputmode="decimal" maxlength="8" hint="What guests pay per hour for the captain." :error="$dialogError('listing-approve', 'captain_rate')" />
                        <x-form.input name="commission" id="approve-commission" label="Commission for this owner (%)" :value="old('commission', Money::percentInput($ownerCommissionBp))" inputmode="decimal" maxlength="5" placeholder="{{ Money::percentInput($commissionBp) }}" hint="Empty = the default {{ Money::percent($commissionBp) }}." :error="$dialogError('listing-approve', 'commission')" />
                        <x-form.input name="slug" id="approve-slug" label="Address on the site" :value="old('slug', $suggestedSlug)" required maxlength="120" hint="/yachts/{{ $suggestedSlug }}" :error="$dialogError('listing-approve', 'slug')" />
                    </div>
                    <fieldset>
                        <legend class="text-sm font-bold text-navy-800">Experiences this boat offers</legend>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            @foreach ($experiences as $experience)
                                <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm text-navy-800 hover:bg-navy-50">
                                    <input type="checkbox" name="experiences[]" value="{{ $experience->slug }}" @checked(in_array($experience->slug, old('experiences', $boat->experiences->pluck('slug')->all()), true)) class="h-4 w-4 rounded border-navy-300 text-navy-950">
                                    {{ $experience->name }}
                                </label>
                            @endforeach
                        </div>
                        @if ($dialogError('listing-approve', 'experiences') || $dialogError('listing-approve', 'experiences.0'))
                            <p class="mt-1 text-xs font-semibold text-red-600" data-field-error>{{ $dialogError('listing-approve', 'experiences') ?? $dialogError('listing-approve', 'experiences.0') }}</p>
                        @endif
                    </fieldset>
                    <p class="text-xs text-navy-500">The boat goes live at once, the insurance is marked checked, and the owner gets an email.</p>
                </x-admin.sensitive-form>
            </x-admin.modal>

            <x-admin.modal id="listing-changes" title="Request changes" :open="$reopen('listing-changes')">
                <x-admin.sensitive-form id="listing-changes" :action="route('admin.listings.changes', $boat)" submit="Send to owner">
                    <x-form.textarea name="note" id="listing-changes-note" label="What should the owner change? (sent to them)" rows="4" required maxlength="2000" :value="old('dialog') === 'listing-changes' ? old('note') : null" :error="$dialogError('listing-changes', 'note')" />
                </x-admin.sensitive-form>
            </x-admin.modal>

            <x-admin.modal id="listing-reject" title="Reject listing" :open="$reopen('listing-reject')">
                <x-admin.sensitive-form id="listing-reject" :action="route('admin.listings.reject', $boat)" submit="Reject listing" danger>
                    <x-form.textarea name="note" id="listing-reject-note" label="Why it can't be listed (sent to the owner)" rows="4" required maxlength="2000" :value="old('dialog') === 'listing-reject' ? old('note') : null" :error="$dialogError('listing-reject', 'note')" />
                </x-admin.sensitive-form>
            </x-admin.modal>
        @endpush
    @endif
@endsection
