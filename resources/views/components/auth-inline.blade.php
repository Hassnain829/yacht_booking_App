{{--
    Log in or create an account without leaving the page (checkout 4.5, List your boat 6.1 — in a dialog there).
    Fortify's own endpoints; the page stores `url.intended`, so the visitor comes back to it afterwards. Tabs: ui/tabs.js.
    `bare` drops the card (for a dialog, which is the card).
    <x-auth-inline login-cta="Log in and continue" register-cta="Create account and continue" phone-hint="…" />
--}}
@props(['loginCta' => 'Log in and continue', 'registerCta' => 'Create account and continue', 'phoneHint' => null, 'bare' => false])

@php
    $tabOn = 'flex-1 rounded-full bg-navy-950 px-5 py-2.5 text-sm font-bold text-white';
    $tabOff = 'flex-1 rounded-full px-5 py-2.5 text-sm font-bold text-navy-600 hover:text-navy-950';
    $signUp = old('first_name') !== null || $errors->has('first_name') || $errors->has('terms') || $errors->has('password_confirmation');
@endphp

<div {{ $attributes->class(['rounded-[2rem] bg-white p-6 shadow-card ring-1 ring-navy-100 md:p-8' => ! $bare]) }}>
    <div class="flex gap-1 rounded-full bg-navy-50 p-1" role="tablist" aria-label="Log in or create an account" data-tabs data-tab-on="{{ $tabOn }}" data-tab-off="{{ $tabOff }}">
        <button type="button" role="tab" id="tab-login" aria-controls="panel-login" aria-selected="{{ $signUp ? 'false' : 'true' }}" class="{{ $signUp ? $tabOff : $tabOn }}">Log in</button>
        <button type="button" role="tab" id="tab-register" aria-controls="panel-register" aria-selected="{{ $signUp ? 'true' : 'false' }}" class="{{ $signUp ? $tabOn : $tabOff }}">Create an account</button>
    </div>

    <div id="panel-login" role="tabpanel" aria-labelledby="tab-login" @if ($signUp) hidden @endif>
        <form method="POST" action="{{ url('/login') }}" class="mt-6 space-y-5">
            @csrf
            <x-form.input name="email" id="login-email" type="email" label="Email" required autocomplete="username" maxlength="254" placeholder="you@email.com" icon="mail" />
            <x-form.password name="password" id="login-password" label="Password" autocomplete="current-password" maxlength="128">
                <x-slot:aside><a href="{{ route('password.request') }}" class="text-xs font-bold text-brass-600 hover:text-brass-700">Forgot password?</a></x-slot:aside>
            </x-form.password>
            <x-form.checkbox name="remember">Keep me logged in on this device</x-form.checkbox>
            <x-button type="submit" size="block">{{ $loginCta }}</x-button>
        </form>
    </div>

    <div id="panel-register" role="tabpanel" aria-labelledby="tab-register" @unless ($signUp) hidden @endunless>
        <form method="POST" action="{{ url('/register') }}" class="mt-6 grid gap-5 sm:grid-cols-2">
            @csrf
            <x-form.input name="first_name" label="First name" required autocomplete="given-name" maxlength="60" />
            <x-form.input name="last_name" label="Last name" required autocomplete="family-name" maxlength="60" />
            <x-form.input name="email" id="register-email" type="email" label="Email" required autocomplete="email" maxlength="254" placeholder="you@email.com" class="sm:col-span-2" />
            <x-form.input name="phone" type="tel" label="Mobile phone" autocomplete="tel" maxlength="30" placeholder="(312) 555-0100" :hint="$phoneHint" class="sm:col-span-2" />
            <x-form.password name="password" id="register-password" label="Password" autocomplete="new-password" minlength="12" maxlength="128" hint="At least 12 characters, with upper- and lower-case letters and a number." class="sm:col-span-2" />
            <x-form.password name="password_confirmation" id="register-password-confirmation" label="Confirm password" autocomplete="new-password" minlength="12" maxlength="128" data-match="register-password" class="sm:col-span-2" />
            <x-form.checkbox name="terms" required class="sm:col-span-2">I agree to the <a href="{{ route('legal.terms') }}" target="_blank" class="font-bold text-navy-950 underline">Terms of Service</a> and the <a href="{{ route('legal.privacy') }}" target="_blank" class="font-bold text-navy-950 underline">Privacy Policy</a>.</x-form.checkbox>
            <x-form.checkbox name="marketing" class="sm:col-span-2">Send me seasonal offers (optional).</x-form.checkbox>
            <x-button type="submit" size="block" class="sm:col-span-2">{{ $registerCta }}</x-button>
        </form>
    </div>
</div>
