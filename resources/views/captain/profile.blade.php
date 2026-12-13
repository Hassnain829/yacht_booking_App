@extends('layouts.app', [
    'title' => 'Captain profile',
    'page' => 'captain',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

@php
    $license = $errors->getBag('license');
    $waiting = is_array($captain->license_changes) ? $captain->license_changes : null;
@endphp

@section('content')
    <x-captain.shell active="profile" heading="Profile & license" :unread="$unread" intro="Guests see your name, photo and bio on their trip page. Your phone, license and pay stay with our team.">
        <div class="mt-10 grid gap-6 lg:grid-cols-2">
            <section class="rounded-[2rem] bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-8">
                <h2 class="font-display text-2xl text-navy-950">About you</h2>
                <form method="POST" action="{{ route('captain.profile.update') }}" enctype="multipart/form-data" class="mt-6 space-y-5">
                    @csrf
                    @method('PUT')
                    <x-form.input name="phone" type="tel" label="Phone" :value="$captain->phone" required maxlength="30" autocomplete="tel" hint="For our team only." />
                    <x-form.textarea name="bio" label="Bio (guests see it)" :value="$captain->bio" rows="4" maxlength="2000" />
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-form.input name="years_experience" type="number" label="Years of experience" :value="$captain->years_experience" min="0" max="70" />
                        <x-form.input name="languages_text" label="Languages" :value="implode(', ', $captain->languages ?? [])" maxlength="200" placeholder="English, Spanish" hint="Separated by commas." :error="$errors->first('languages') ?: $errors->first('languages.*')" />
                    </div>
                    <x-form.file name="photo" label="{{ $captain->photo_path ? 'Replace your photo' : 'Photo' }}" :preview="$captain->photoUrl()" :preview-alt="$captain->name" remove-label="Remove the photo" hint="JPG, PNG or WEBP, at least 300 × 300 px." />
                    <x-button type="submit" variant="dark">Save profile</x-button>
                </form>
            </section>

            <section class="scroll-mt-28 rounded-[2rem] bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-8" id="license">
                <h2 class="font-display text-2xl text-navy-950">License</h2>
                <dl class="mt-5 grid gap-4 rounded-2xl bg-navy-50 p-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Type</dt><dd class="mt-1 font-semibold text-navy-950">{{ $captain->license_type->label() }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Number</dt><dd class="mt-1 font-semibold text-navy-950">{{ $captain->maskedLicense() ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Expires</dt><dd @class(['mt-1 font-semibold', 'text-red-700' => $captain->licenseExpired(), 'text-amber-700' => $captain->licenseExpiresSoon(), 'text-navy-950' => ! $captain->licenseExpired() && ! $captain->licenseExpiresSoon()])>{{ $captain->license_expires_on?->format('M j, Y') ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Guests allowed</dt><dd class="mt-1 font-semibold text-navy-950">{{ $captain->max_passengers_licensed }}</dd></div>
                </dl>
                @if ($captain->documents->isNotEmpty())
                    <ul class="mt-4 space-y-2">
                        @foreach ($captain->documents as $document)
                            <li class="flex items-center gap-2 text-sm"><i data-lucide="file-text" class="h-4 w-4 shrink-0 text-navy-400"></i><a href="{{ route('files.show', $document->uuid) }}" target="_blank" rel="noopener" class="truncate font-semibold text-navy-950 hover:underline">{{ $document->original_name }}</a></li>
                        @endforeach
                    </ul>
                @endif

                @if ($waiting)
                    <p class="mt-6 flex items-start gap-2 rounded-xl bg-amber-50 p-4 text-sm text-amber-800 ring-1 ring-amber-200"><i data-lucide="hourglass" class="mt-0.5 h-4 w-4 shrink-0"></i>Your new details (expires {{ \Illuminate\Support\Carbon::parse($waiting['license_expires_on'])->format('M j, Y') }}) are waiting for our team. Sending new ones replaces them.</p>
                @endif

                <h3 class="mt-8 font-bold text-navy-950">Renewed or changed license?</h3>
                <p class="mt-1 text-sm text-navy-500">Our team checks the new details before they apply. Add the license document when the number changes.</p>
                <form method="POST" action="{{ route('captain.profile.license') }}" enctype="multipart/form-data" class="mt-5 space-y-5">
                    @csrf
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-form.select name="license_type" id="license-type" label="License type" :options="$licenseTypes" :value="$captain->license_type->value" required :error="$license->first('license_type')" />
                        <x-form.input name="license_number" id="license-number" label="New license number" maxlength="40" autocomplete="off" hint="Leave empty to keep the saved number." :error="$license->first('license_number')" />
                        <x-form.input name="license_expires_on" id="license-expires" type="date" label="Expires" :value="$captain->license_expires_on?->toDateString()" required :error="$license->first('license_expires_on')" />
                        <x-form.input name="max_passengers_licensed" id="license-passengers" type="number" label="Guests allowed" :value="$captain->max_passengers_licensed" required min="1" max="150" :error="$license->first('max_passengers_licensed')" />
                    </div>
                    <x-form.file name="license_document" id="license-document" label="License document" accept="application/pdf,image/jpeg,image/png,image/webp" hint="PDF or photo, up to {{ (int) config('media.max_kb') / 1024 }} MB." :error="$license->first('license_document')" />
                    <x-button type="submit" variant="outline">Send to our team</x-button>
                </form>
            </section>
        </div>
    </x-captain.shell>
@endsection
