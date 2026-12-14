@extends('layouts.auth', ['title' => in_array($action, ['confirm', 'confirmed'], true) ? 'Newsletter' : 'Unsubscribe'])

{{--
    The newsletter's emailed links (PLAN 9.2): the link opens this page (GET never changes data); the button posts to
    the same signed URL. Then the done state. Only the address is shown — the person holding the link owns it.
--}}
@php
    [$icon, $heading, $text] = match ($action) {
        'confirm' => ['mail-check', 'Confirm your subscription', 'Get our seasonal yacht deals at '.$subscriber->email.'? One or two emails a month; unsubscribe any time.'],
        'confirmed' => ['circle-check', 'You\'re subscribed', 'Thanks! Watch your inbox for seasonal deals. Every email has a link to unsubscribe.'],
        'unsubscribe' => ['mail-x', 'Unsubscribe', 'Stop sending our newsletter to '.$subscriber->email.'?'],
        default => ['circle-check', 'You\'re unsubscribed', 'You won\'t get our newsletter any more. Changed your mind? Sign up again from the footer of our site.'],
    };
@endphp

@section('form')
    <span class="grid h-14 w-14 place-items-center rounded-2xl bg-brass-100 text-brass-700"><i data-lucide="{{ $icon }}" class="h-6 w-6"></i></span>
    <h1 class="mt-6 font-display text-4xl text-navy-950">{{ $heading }}</h1>
    <p class="mt-2 break-words text-sm leading-relaxed text-navy-500">{{ $text }}</p>

    @if (in_array($action, ['confirm', 'unsubscribe'], true))
        <form method="POST" action="{{ request()->fullUrl() }}" class="mt-8">
            @csrf
            <x-button type="submit" size="block">{{ $action === 'confirm' ? 'Yes, subscribe me' : 'Unsubscribe' }}</x-button>
        </form>
    @else
        <x-button :href="route('home')" size="block" class="mt-8">Back to the site</x-button>
    @endif
@endsection
