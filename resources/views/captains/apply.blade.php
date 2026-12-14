@extends('layouts.app', [
    'title' => 'Captain with us',
    'description' => 'Licensed USCG captains: apply to take private yacht charters on Lake Michigan and the Chicago River with Chicago Yacht Booking.',
    'page' => 'captain-apply',
])

@php
    $today = now(config('app.display_timezone'))->toDateString();
@endphp

@section('content')
    <x-page-hero image="images/cockpit.jpg" crumb="Captain with us" class="pb-36!" image-class="opacity-45" overlay-class="from-navy-950/80 via-navy-950/50 to-navy-950"
                 intro="Licensed captains take private charters on Lake Michigan and the Chicago River with us. Pick the trips that fit your schedule — the first captain to accept an offer gets the trip.">
        Captain <em>with us</em>
    </x-page-hero>

    <section class="relative z-10 -mt-24 pb-24">
        <div class="container">
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach ([
                    ['badge-check', 'Licensed captains', 'A USCG OUPV or Master license, checked by our team.'],
                    ['calendar-check', 'Your schedule', 'Mark your days off; accept only the trips you want.'],
                    ['banknote', 'Clear pay', 'Every offer shows what the trip pays before you accept.'],
                ] as [$icon, $cardTitle, $text])
                    <div class="reveal rounded-3xl bg-white p-6 shadow-card ring-1 ring-navy-100" data-delay="{{ $loop->index }}">
                        <span class="grid h-12 w-12 place-items-center rounded-2xl bg-navy-950 text-brass-300"><i data-lucide="{{ $icon }}" class="h-5 w-5"></i></span>
                        <p class="mt-5 text-lg font-bold text-navy-950">{{ $cardTitle }}</p>
                        <p class="mt-1 text-sm text-navy-500">{{ $text }}</p>
                    </div>
                @endforeach
            </div>

            <div class="mx-auto mt-12 max-w-3xl rounded-[2rem] bg-white p-7 shadow-card ring-1 ring-navy-100 md:p-10">
                @if (! $user)
                    <h2 class="font-display text-3xl text-navy-950">Start your application</h2>
                    <p class="mt-2 text-sm text-navy-500">Create an account (or log in), confirm your email, then fill in your license details. It takes about five minutes.</p>
                    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                        <x-button :href="route('register')" variant="dark" size="lg">Create an account</x-button>
                        <x-button :href="route('login')" variant="outline" size="lg">Log in</x-button>
                    </div>
                @elseif (! $canApply)
                    <h2 class="font-display text-3xl text-navy-950">This account can't apply</h2>
                    <p class="mt-2 text-sm text-navy-500">Each account has one role. {{ $user->isOwner() ? 'Boat owner accounts can\'t also be captains: please apply with a different email.' : 'Please contact us if you would like to captain with us.' }}</p>
                    <x-button :href="route('contact')" variant="outline" class="mt-6">Contact us</x-button>
                @elseif (! $user->hasVerifiedEmail())
                    <h2 class="font-display text-3xl text-navy-950">Confirm your email first</h2>
                    <p class="mt-2 text-sm text-navy-500">We sent a link to {{ $user->email }}. Open it, then come back to this page.</p>
                    <x-button :href="route('verification.notice')" variant="dark" class="mt-6">Resend the link</x-button>
                @else
                    <h2 class="font-display text-3xl text-navy-950">Your captain application</h2>
                    <p class="mt-2 text-sm text-navy-500">Applying as <span class="font-semibold text-navy-950">{{ $user->name }}</span> ({{ $user->email }}). Fields marked * are required.</p>
                    <form method="POST" action="{{ route('captains.apply.store') }}" enctype="multipart/form-data" class="mt-8 space-y-8">
                        @csrf
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-form.input name="phone" type="tel" label="Phone" :value="$user->phone" required maxlength="30" autocomplete="tel" placeholder="(312) 000-0000" hint="For our team only." />
                            <x-form.input name="years_experience" type="number" label="Years of experience" min="0" max="70" />
                            <x-form.input name="languages_text" label="Languages" maxlength="200" placeholder="English, Spanish" hint="Separated by commas." :error="$errors->first('languages') ?: $errors->first('languages.*')" class="sm:col-span-2" />
                            <x-form.textarea name="bio" label="About you (guests see it)" rows="4" maxlength="2000" class="sm:col-span-2" placeholder="Where you've captained, what guests love about your trips…" />
                        </div>

                        <fieldset class="rounded-3xl bg-navy-50 p-5 md:p-6">
                            <legend class="sr-only">License</legend>
                            <p class="font-bold text-navy-950">Your license</p>
                            <div class="mt-5 grid gap-5 sm:grid-cols-2">
                                <x-form.select name="license_type" label="License type" :options="$licenseTypes" required placeholder="Choose" hint="OUPV (six-pack): at most 6 guests." />
                                <x-form.input name="license_number" label="License number" required maxlength="40" autocomplete="off" hint="Stored encrypted." />
                                <x-form.input name="license_expires_on" type="date" label="Expires" required :min="$today" />
                                <x-form.input name="max_passengers_licensed" type="number" label="Guests allowed" required min="1" max="150" />
                                <x-form.file name="license_document" label="License document *" accept="application/pdf,image/jpeg,image/png,image/webp" hint="A PDF or a clear photo. Only our team sees it." class="sm:col-span-2" />
                                <x-form.file name="photo" label="Your photo (optional)" hint="Guests see it. At least 300 × 300 px." class="sm:col-span-2" />
                            </div>
                        </fieldset>

                        <x-form.checkbox name="confirm" required>I confirm my license details are true, and that I'll keep my license valid while I captain with Chicago Yacht Booking.</x-form.checkbox>
                        <x-turnstile />
                        @error('turnstile')<p class="text-sm font-semibold text-red-600" role="alert" data-field-error>{{ $message }}</p>@enderror
                        <x-button type="submit" variant="dark" size="xl" class="w-full sm:w-auto">Send my application</x-button>
                    </form>
                @endif
            </div>
        </div>
    </section>
@endsection
