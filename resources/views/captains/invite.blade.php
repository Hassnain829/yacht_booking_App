@extends('layouts.auth', ['title' => 'Captain invite'])

@section('form')
    <h1 class="font-display text-4xl text-navy-950">Welcome aboard</h1>
    <p class="mt-2 text-sm text-navy-500">Our team invited {{ $captain->name }} (<span class="font-semibold text-navy-950">{{ $captain->email }}</span>) to captain with Chicago Yacht Booking.</p>

    @if ($wrongAccount)
        <p class="mt-8 rounded-xl bg-amber-50 p-4 text-sm text-amber-800 ring-1 ring-amber-200">You're logged in as {{ $user->email }}. This invite is for {{ $captain->email }}{{ $user->isCustomer() ? '' : ', and this account already has another role' }}. Log out, then open the invite link again.</p>
        <form method="POST" action="{{ url('/logout') }}" class="mt-6">
            @csrf
            <x-button type="submit" variant="outline" size="block">Log out</x-button>
        </form>
    @elseif ($existing)
        <p class="mt-8 text-sm text-navy-600">An account already uses this email. Log in with it, and you'll come back here to accept.</p>
        <x-button :href="route('login')" size="block" class="mt-6">Log in to accept</x-button>
    @else
        <form method="POST" action="{{ $action }}" class="mt-8 space-y-5">
            @csrf
            @guest
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-form.input name="first_name" label="First name" required maxlength="60" autocomplete="given-name" />
                    <x-form.input name="last_name" label="Last name" required maxlength="60" autocomplete="family-name" />
                </div>
                <x-form.password name="password" id="f-invite-password" label="Choose a password" autocomplete="new-password" minlength="12" maxlength="128" hint="At least 12 characters, with upper- and lower-case letters and a number." />
                <x-form.password name="password_confirmation" label="Confirm password" autocomplete="new-password" minlength="12" maxlength="128" data-match="f-invite-password" />
            @else
                <p class="text-sm text-navy-600">Accepting turns <span class="font-semibold text-navy-950">{{ $user->email }}</span> into your captain account. You can still book trips with it.</p>
            @endguest
            <x-form.checkbox name="terms" required>I agree to the <a href="{{ route('legal.terms') }}" class="font-semibold underline">Terms of Service</a> and the <a href="{{ route('legal.privacy') }}" class="font-semibold underline">Privacy Policy</a>.</x-form.checkbox>
            <x-button type="submit" size="block">Set up my captain account</x-button>
        </form>
    @endif
@endsection
