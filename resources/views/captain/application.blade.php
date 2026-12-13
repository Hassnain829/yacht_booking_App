@extends('layouts.app', [
    'title' => 'Captain application',
    'page' => 'captain',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

@use('App\Enums\CaptainApplicationStatus')

@php
    $rejected = $captain->application_status === CaptainApplicationStatus::Rejected || $captain->trashed();
@endphp

@section('content')
    <x-captain.shell active="dashboard" heading="Captain dashboard" :unread="$unread" :nav="false">
        <div class="mt-10 rounded-[2rem] bg-white p-7 text-center shadow-card ring-1 ring-navy-100 md:p-12">
            <span @class(['mx-auto grid h-16 w-16 place-items-center rounded-full', 'bg-red-50 text-red-600' => $rejected, 'bg-brass-100 text-brass-700' => ! $rejected])>
                <i data-lucide="{{ $rejected ? 'circle-x' : 'hourglass' }}" class="h-8 w-8"></i>
            </span>
            @if ($rejected)
                <h2 class="mt-6 font-display text-3xl text-navy-950">Your application was not approved</h2>
                @if ($captain->rejection_reason)
                    <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed text-navy-600">{{ $captain->rejection_reason }}</p>
                @endif
                <p class="mx-auto mt-3 max-w-lg text-sm text-navy-500">If something changed — for example a renewed license — reply to our email or contact us.</p>
                <x-button :href="route('contact')" variant="outline" class="mt-8">Contact us</x-button>
            @else
                <h2 class="mt-6 font-display text-3xl text-navy-950">Your application is being reviewed</h2>
                <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed text-navy-500">Our team checks every captain's license before they take trips with us. We'll email you as soon as it's done — usually within two business days.</p>
                <dl class="mx-auto mt-8 grid max-w-xl gap-4 rounded-3xl bg-navy-50 p-5 text-left text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">License</dt><dd class="mt-1 font-semibold text-navy-950">{{ $captain->license_type->label() }} · {{ $captain->maskedLicense() ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Expires</dt><dd class="mt-1 font-semibold text-navy-950">{{ $captain->license_expires_on?->format('M j, Y') ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Guests allowed</dt><dd class="mt-1 font-semibold text-navy-950">{{ $captain->max_passengers_licensed }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-navy-400">Applied</dt><dd class="mt-1 font-semibold text-navy-950">{{ $captain->created_at->timezone(config('app.display_timezone'))->format('M j, Y') }}</dd></div>
                </dl>
            @endif
        </div>
    </x-captain.shell>
@endsection
