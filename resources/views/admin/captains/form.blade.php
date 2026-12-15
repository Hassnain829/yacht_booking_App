@extends('layouts.admin', ['title' => $captain->exists ? $captain->name : 'Add a captain', 'active' => 'captains'])

@use('App\Enums\CaptainApplicationStatus')

@php
    $editing = $captain->exists;
    $trashed = $editing && $captain->trashed();
    $pending = $editing && ! $trashed && $captain->user_id !== null && $captain->application_status === CaptainApplicationStatus::Pending;
    $changes = $editing && ! $trashed && is_array($captain->license_changes) ? $captain->license_changes : null;
    $sensitiveErrors = $errors->getBag('sensitive');
    $dialogError = fn (string $dialog, string $field) => old('dialog') === $dialog ? $sensitiveErrors->first($field) : null;
    $reopen = fn (string $dialog) => old('dialog') === $dialog && $sensitiveErrors->any();
    $daysOffErrors = $errors->getBag('daysOff');
    $tz = config('app.display_timezone');
@endphp

@section('content')
    <x-admin.page-header :title="$editing ? $captain->name : 'Add a captain'" :back="['All captains', route('admin.captains.index', $trashed ? ['view' => 'trash'] : [])]"
        description="Guests see the name, photo and bio on their trip page. Email, phone, license and pay stay internal.">
        @if ($trashed)
            <x-slot:actions><x-admin.pill tone="danger">In the Trash</x-admin.pill></x-slot:actions>
        @elseif ($editing && $captain->licenseExpired())
            <x-slot:actions><x-admin.pill tone="danger">License expired</x-admin.pill></x-slot:actions>
        @elseif ($editing && $captain->licenseExpiresSoon())
            <x-slot:actions><x-admin.pill tone="warning">License expires soon</x-admin.pill></x-slot:actions>
        @endif
    </x-admin.page-header>

    @if ($trashed)
        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <x-admin.card title="Details" class="lg:col-span-2">
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Email</dt><dd class="mt-1 text-navy-900">{{ $captain->email }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">License</dt><dd class="mt-1 text-navy-900">{{ $captain->license_type->label() }} · {{ $captain->maskedLicense() ?? '—' }}</dd></div>
                </dl>
                <p class="mt-5 text-xs text-navy-500">Restore the captain to edit the profile.</p>
            </x-admin.card>
            <x-admin.lifecycle :record="$captain" label="captain" :delete-blockers="$deleteBlockers" :routes="[
                'restore' => route('admin.captains.restore', $captain),
                'destroy' => route('admin.captains.destroy', $captain),
            ]" />
        </div>
    @else
        @php
            // 10.B.6: the one thing to do next with this captain (the cards below hold the forms).
            $next = match (true) {
                ! $editing => null,
                $pending => ['warning', 'user-check', 'Decide on '.$captain->name.'’s application', 'Check the license document, then approve (with their pay rate) or don’t approve. They are emailed either way.', null],
                (bool) $changes => ['warning', 'file-pen-line', 'Review the license changes', 'The captain sent a new license. Nothing changes until you approve it.', '#license-review'],
                $captain->licenseExpired() => ['danger', 'circle-alert', 'The license has expired', 'They can’t get offers or be given trips until it is renewed. Update the license below once they send the new one.', null],
                $captain->user_id === null => ['info', 'send', 'Invite '.$captain->name.' to their captain dashboard', 'Without a login they can’t get trip offers or see their trips.', '#account'],
                $captain->application_status === CaptainApplicationStatus::Rejected => ['muted', 'user-x', 'Not approved', 'Their application wasn’t approved, so they can’t take trips.', null],
                ! $captain->is_active => ['muted', 'circle-pause', 'Inactive', 'They can’t be given trips. Tick Active under Pay and status to bring them back.', null],
                $captain->licenseExpiresSoon() => ['warning', 'alarm-clock', 'The license expires '.$captain->license_expires_on->format('M j, Y'), 'Ask them to renew it and send the new one from their dashboard.', null],
                default => ['success', 'circle-check', 'Ready for trips', 'Approved, active and licensed: they get offers for trips they are free for.', null],
            };
        @endphp
        @if ($next)
            <x-admin.next-step class="mt-6" :tone="$next[0]" :icon="$next[1]" :title="$next[2]" :action="$next[4] ? ['#account' => 'Send the invite', '#license-review' => 'Review the changes'][$next[4]] : null" :href="$next[4]">{{ $next[3] }}</x-admin.next-step>
        @endif

        @if ($pending)
            <x-admin.card title="Captain application" class="mt-6">
                <p class="text-sm text-navy-600">{{ $captain->name }} ({{ $captain->user?->email }}) applied on {{ $captain->created_at->timezone($tz)->format('M j, Y') }}. Check the license document below before you decide; they are emailed either way.</p>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-4">
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">License</dt><dd class="mt-1 text-navy-900">{{ $captain->license_type->label() }} · {{ $captain->maskedLicense() ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Expires</dt><dd class="mt-1 text-navy-900">{{ $captain->license_expires_on?->format('M j, Y') ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Guests allowed</dt><dd class="mt-1 text-navy-900">{{ $captain->max_passengers_licensed }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Documents</dt><dd class="mt-1 text-navy-900">{{ $captain->documents->count() }} · <a href="#documents" class="font-semibold underline">see below</a></dd></div>
                </dl>
                <div class="mt-5 flex flex-wrap gap-3">
                    <x-button type="button" variant="dark" size="sm" icon-left="badge-check" data-open-modal="approve-captain">Approve</x-button>
                    <x-button type="button" variant="outline" size="sm" data-open-modal="reject-captain">Don't approve</x-button>
                </div>
            </x-admin.card>
        @endif

        @if ($changes)
            <x-admin.card title="License changes to review" id="license-review" class="mt-6 scroll-mt-24">
                <p class="text-sm text-navy-600">Sent by the captain on {{ $captain->license_changes_at?->timezone($tz)->format('M j, Y · g:i A') }}. They apply only once you approve them.</p>
                <x-admin.table min="min-w-[32rem]" class="mt-4">
                    <x-slot:head><th scope="col">Detail</th><th scope="col">Now</th><th scope="col">New</th></x-slot:head>
                    <tr><td>Type</td><td>{{ $captain->license_type->label() }}</td><td class="font-semibold">{{ \App\Enums\LicenseType::tryFrom((string) $changes['license_type'])?->label() ?? '—' }}</td></tr>
                    <tr><td>Number</td><td>{{ $captain->maskedLicense() ?? '—' }}</td><td class="font-semibold">{{ filled($changes['license_number'] ?? null) ? '•••• '.mb_substr((string) $changes['license_number'], -4) : 'unchanged' }}</td></tr>
                    <tr><td>Expires</td><td>{{ $captain->license_expires_on?->format('M j, Y') ?? '—' }}</td><td class="font-semibold">{{ \Illuminate\Support\Carbon::parse($changes['license_expires_on'])->format('M j, Y') }}</td></tr>
                    <tr><td>Guests allowed</td><td>{{ $captain->max_passengers_licensed }}</td><td class="font-semibold">{{ $changes['max_passengers_licensed'] }}</td></tr>
                </x-admin.table>
                @if (filled($changes['document'] ?? null))
                    <p class="mt-3 text-sm"><a href="{{ route('files.show', $changes['document']) }}" target="_blank" rel="noopener" class="font-semibold text-navy-950 underline">Open the new license document</a></p>
                @endif
                <div class="mt-5 flex flex-wrap gap-3">
                    <x-button type="button" variant="dark" size="sm" data-open-modal="license-approve">Approve changes</x-button>
                    <x-button type="button" variant="outline" size="sm" data-open-modal="license-decline">Decline</x-button>
                </div>
            </x-admin.card>
        @endif

        <form method="POST" action="{{ $editing ? route('admin.captains.update', $captain) : route('admin.captains.store') }}" enctype="multipart/form-data" class="mt-6 grid gap-6 lg:grid-cols-3">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <div class="min-w-0 space-y-6 lg:col-span-2">
                <x-admin.card title="Profile">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-form.input name="name" label="Full name" :value="$captain->name" required maxlength="120" class="sm:col-span-2" />
                        <x-form.input name="email" type="email" label="Email (the captain's own)" :value="$captain->email" required maxlength="254" hint="Trip offers and assignments go here." />
                        <x-form.input name="phone" type="tel" label="Phone" :value="$captain->phone" maxlength="30" />
                        <x-form.textarea name="bio" label="Bio (guests see it)" :value="$captain->bio" rows="4" maxlength="2000" data-counter data-counter-soft="160" hint="The About page shows the first 160 characters." class="sm:col-span-2" />
                        <x-form.input name="years_experience" type="number" label="Years of experience" :value="$captain->years_experience" min="0" max="70" />
                        <x-form.input name="languages_text" label="Languages" :value="implode(', ', $captain->languages ?? [])" maxlength="200" placeholder="English, Spanish" hint="Separated by commas." :error="$errors->first('languages') ?: $errors->first('languages.*')" />
                        <x-form.input name="slug" label="Web address" :value="$captain->slug" maxlength="120" placeholder="made from the name" hint="Leave empty to make it from the name." class="sm:col-span-2" />
                    </div>
                </x-admin.card>

                <x-admin.card title="License">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-form.select name="license_type" label="License type" :options="$licenseTypes" :value="$captain->license_type?->value" required hint="OUPV (six-pack) captains can take at most 6 guests." />
                        <x-form.input name="license_number" label="License number" maxlength="40" autocomplete="off" :required="! $editing"
                            :placeholder="$captain->maskedLicense() ?? ''" :hint="$editing ? 'Stored encrypted. Leave empty to keep the saved number.' : 'Stored encrypted; never shown in full again.'" />
                        <x-form.input name="license_expires_on" type="date" label="License expires" :value="$captain->license_expires_on?->toDateString()" required />
                        <x-form.input name="max_passengers_licensed" type="number" label="Passengers allowed" :value="$captain->max_passengers_licensed" required min="1" max="150" />
                    </div>
                </x-admin.card>
            </div>

            <x-admin.form-aside>
                <x-admin.card title="Photo">
                    <x-form.file name="photo" label="{{ $captain->photo_path ? 'Replace the photo' : 'Photo' }}" :preview="$captain->photoUrl()" :preview-alt="$captain->name" remove-label="Remove the photo" hint="JPG, PNG, WEBP or GIF, at least 300 × 300 px." />
                </x-admin.card>

                @if ($editing)
                    <x-admin.card title="Login" id="account" class="scroll-mt-24">
                        <p class="flex items-center gap-2 text-sm font-semibold text-navy-950">
                            <x-admin.pill :tone="$captain->user_id ? $captain->application_status->tone() : 'muted'">{{ $captain->accountLabel() }}</x-admin.pill>
                        </p>
                        @if ($captain->user)
                            <p class="mt-3 text-xs text-navy-500">Logs in as <a href="{{ route('admin.users.show', $captain->user) }}" class="font-semibold text-navy-950 underline">{{ $captain->user->email }}</a>.@if ($captain->approved_at) Approved {{ $captain->approved_at->timezone($tz)->format('M j, Y') }}.@endif</p>
                        @else
                            <p class="mt-3 text-xs text-navy-500">Captains need a login to get trip offers. The invite goes to {{ $captain->email }} and works for {{ $inviteUrlDays }} days; a new invite replaces the old link.</p>
                            <x-button type="submit" form="invite-captain" variant="outline" size="sm" icon-left="send" class="mt-3">{{ $captain->invited_at ? 'Send the invite again' : 'Send invite' }}</x-button>
                            @if ($errors->getBag('invite')->any())
                                <p data-field-error class="mt-2 text-xs font-semibold text-red-600">{{ $errors->getBag('invite')->first() }}</p>
                            @endif
                        @endif
                    </x-admin.card>
                @endif

                <x-admin.card title="Pay and status">
                    <div class="space-y-5">
                        <x-form.input name="pay_rate" label="Pay rate (USD per hour)" :value="\App\Support\Money::input($captain->pay_rate_cents)" required inputmode="decimal" maxlength="8" hint="Internal; never shown to guests. A new rate counts for trips given from now on." />
                        @if ($editing)
                            <a href="{{ route('admin.captains.pay', $captain) }}" class="inline-flex items-center gap-1.5 text-sm font-bold text-brass-600 hover:text-brass-700"><i data-lucide="wallet" class="h-4 w-4"></i>Earnings and payments</a>
                        @endif
                        <x-form.checkbox name="is_active" hidden-zero :checked="$captain->is_active">Active<span class="block text-xs text-navy-500">Inactive captains can't be assigned.</span></x-form.checkbox>
                        <x-form.checkbox name="is_public" hidden-zero :checked="$captain->is_public">Show on the site (About page)</x-form.checkbox>
                        <x-form.input name="sort" label="Order" type="number" :value="$captain->sort" required min="0" max="9999" />
                    </div>
                </x-admin.card>

                <x-admin.on-website :link="$editing && $captain->is_public ? route('about') : null" note="On the About page only when “Show on the site” is on and the captain is approved and active (8 at most, in this order). Phone, email and license number never show." :places="[
                    ['users', 'About page — Meet the crew', 'Name, photo, license type and years, and the first 160 characters of the bio.'],
                    ['mail', 'Guests\' trip emails', 'Their name, once they are the captain of a guest\'s trip.'],
                ]" />

                <x-admin.form-actions :submit="$editing ? 'Save changes' : 'Add captain'" :cancel="route('admin.captains.index')" />

                @if ($editing)
                    <x-admin.lifecycle :record="$captain" label="captain" :trash-blockers="$trashBlockers" :routes="['trash' => route('admin.captains.trash', $captain)]" />
                @endif
            </x-admin.form-aside>

            <x-admin.form-bar :submit="$editing ? 'Save changes' : 'Add captain'" :cancel="route('admin.captains.index')" />
        </form>

        @if ($editing)
            <x-admin.card title="License documents" id="documents" class="mt-6 scroll-mt-24 lg:max-w-3xl">
                <p class="text-xs text-navy-500">Private: only you (and later the captain) can open them.</p>
                @if ($captain->documents->isNotEmpty())
                    <ul class="mt-4 divide-y divide-navy-100">
                        @foreach ($captain->documents as $document)
                            <li class="flex items-center gap-3 py-3">
                                <i data-lucide="file-text" class="h-5 w-5 shrink-0 text-navy-400"></i>
                                <a href="{{ route('files.show', $document->uuid) }}" class="min-w-0 flex-1 truncate text-sm font-semibold text-navy-950 hover:underline" target="_blank" rel="noopener">{{ $document->original_name }}</a>
                                <span class="text-xs text-navy-400">{{ $document->created_at->timezone(config('app.display_timezone'))->format('M j, Y') }}</span>
                                <form method="POST" action="{{ route('admin.captains.documents.destroy', [$captain, $document->uuid]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg p-1.5 text-red-700 hover:bg-red-50" aria-label="Delete {{ $document->original_name }}"><i data-lucide="x" class="h-4 w-4"></i></button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <form method="POST" action="{{ route('admin.captains.documents.store', $captain) }}" enctype="multipart/form-data" class="mt-4 flex flex-col gap-3 rounded-xl bg-navy-50 p-4 sm:flex-row sm:items-end">
                    @csrf
                    <x-form.file name="document" label="Upload a document" accept="application/pdf,image/jpeg,image/png,image/webp" :error="$errors->document->first('document')" hint="PDF or image, up to {{ (int) config('media.max_kb') / 1024 }} MB." class="flex-1" />
                    <x-button type="submit" variant="dark" icon-left="upload">Upload</x-button>
                </form>
            </x-admin.card>

            <x-admin.card title="Days off" id="days-off" class="mt-6 scroll-mt-24 lg:max-w-3xl">
                <p class="text-xs text-navy-500">No offers or trips on these days. The captain manages them too.</p>
                @if ($daysOff->isNotEmpty())
                    <ul class="mt-4 divide-y divide-navy-100">
                        @foreach ($daysOff as $off)
                            @php
                                $first = $off->starts_at->setTimezone($tz);
                                $last = $off->ends_at->setTimezone($tz)->subDay();
                            @endphp
                            <li class="flex items-center gap-3 py-3">
                                <i data-lucide="calendar-x" class="h-5 w-5 shrink-0 text-navy-400"></i>
                                <span class="min-w-0 flex-1 text-sm font-semibold text-navy-950">{{ $first->isSameDay($last) ? $first->format('D, M j, Y') : $first->format('M j').' – '.$last->format('M j, Y') }}@if ($off->reason)<span class="font-normal text-navy-500"> · {{ $off->reason }}</span>@endif</span>
                                <form method="POST" action="{{ route('admin.captains.days-off.destroy', [$captain, $off]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg p-1.5 text-red-700 hover:bg-red-50" aria-label="Remove these days off"><i data-lucide="x" class="h-4 w-4"></i></button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <form method="POST" action="{{ route('admin.captains.days-off.store', $captain) }}" class="mt-4 grid gap-3 rounded-xl bg-navy-50 p-4 sm:grid-cols-[1fr_1fr_1.4fr_auto] sm:items-end">
                    @csrf
                    <x-form.input name="first_day" id="off-first" type="date" label="First day" required :min="now($tz)->toDateString()" :error="$daysOffErrors->first('first_day')" />
                    <x-form.input name="last_day" id="off-last" type="date" label="Last day" required :min="now($tz)->toDateString()" :error="$daysOffErrors->first('last_day')" />
                    <x-form.input name="reason" id="off-reason" label="Note (optional)" maxlength="120" :error="$daysOffErrors->first('reason')" />
                    <x-button type="submit" variant="dark">Add</x-button>
                </form>
            </x-admin.card>

            @if (! $captain->user_id)
                <form id="invite-captain" method="POST" action="{{ route('admin.captains.invite', $captain) }}" class="hidden">@csrf</form>
            @endif

            @push('modals')
                @if ($pending)
                    <x-admin.modal id="approve-captain" title="Approve {{ $captain->name }}" :open="$reopen('approve-captain')">
                        <x-admin.sensitive-form id="approve-captain" :action="route('admin.captains.approve', $captain)" submit="Approve captain">
                            <x-form.input name="pay_rate" id="approve-pay" label="Pay rate (USD per hour)" required inputmode="decimal" maxlength="8" :value="old('dialog') === 'approve-captain' ? old('pay_rate') : null" hint="Internal. Trip offers show the captain rate × hours." :error="$dialogError('approve-captain', 'pay_rate')" />
                        </x-admin.sensitive-form>
                    </x-admin.modal>
                    <x-admin.modal id="reject-captain" title="Don't approve {{ $captain->name }}" :open="$reopen('reject-captain')">
                        <x-admin.sensitive-form id="reject-captain" :action="route('admin.captains.reject', $captain)" submit="Don't approve" danger>
                            <x-form.textarea name="note" id="reject-note" label="Message to the captain" rows="3" required minlength="10" maxlength="500" placeholder="e.g. The license document is unreadable — please send a clear photo." :value="old('dialog') === 'reject-captain' ? old('note') : null" :error="$dialogError('reject-captain', 'note')" />
                        </x-admin.sensitive-form>
                    </x-admin.modal>
                @endif
                @if ($changes)
                    <x-admin.modal id="license-approve" title="Approve the license changes" :open="$reopen('license-approve')">
                        <x-admin.sensitive-form id="license-approve" :action="route('admin.captains.license', $captain)" submit="Approve changes">
                            <input type="hidden" name="decision" value="approve">
                            <p class="text-sm text-navy-600">The new details replace the saved ones at once.</p>
                        </x-admin.sensitive-form>
                    </x-admin.modal>
                    <x-admin.modal id="license-decline" title="Decline the license changes" :open="$reopen('license-decline')">
                        <x-admin.sensitive-form id="license-decline" :action="route('admin.captains.license', $captain)" submit="Decline changes" danger>
                            <input type="hidden" name="decision" value="decline">
                            <x-form.textarea name="note" id="license-note" label="Message to the captain" rows="3" required minlength="10" maxlength="500" :value="old('dialog') === 'license-decline' ? old('note') : null" :error="$dialogError('license-decline', 'note')" />
                        </x-admin.sensitive-form>
                    </x-admin.modal>
                @endif
            @endpush
        @endif
    @endif
@endsection
