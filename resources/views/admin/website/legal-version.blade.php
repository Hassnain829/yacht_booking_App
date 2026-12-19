@extends('layouts.admin', ['title' => $meta['label'].' · history', 'active' => 'website-legal'])

{{--
    One saved version of a legal page (10.C.5; Admin\LegalPageController::version): read-only, as the website showed
    it (placeholders filled in with today's details). "Use this text" fills the editor with it — saving is still a
    separate step there.
--}}
@php
    $tz = config('app.display_timezone');
    $saved = $version->created_at->timezone($tz)->format('F j, Y · g:i A');
@endphp

@section('content')
    <x-admin.page-header :title="$meta['label']" :description="'The version saved '.$saved.'.'" :back="['Legal pages', route('admin.website.legal.edit', $legalPage)]">
        <x-slot:actions>
            @unless ($isCurrent)
                <x-button :href="route('admin.website.legal.edit', [$legalPage, 'from' => $version->ulid])" variant="dark" icon-left="history">Use this text</x-button>
            @endunless
        </x-slot:actions>
    </x-admin.page-header>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <x-admin.card class="lg:col-span-2">
            <p class="text-xs font-bold uppercase tracking-[0.2em] text-navy-400">Heading</p>
            <p class="mt-1 font-display text-3xl text-navy-950 [&_em]:text-brass-600">{{ \App\Services\SiteContentService::accent($version->heading) }}</p>
            <p class="mt-2 text-sm text-navy-600">{{ $version->intro }}</p>
            <article class="legal mt-6 border-t border-navy-100 pt-2">
                {{ $rendered['html'] }}
            </article>
        </x-admin.card>

        <div class="space-y-6">
            <x-admin.card title="About this version">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-navy-500">Saved</dt><dd class="text-right font-semibold text-navy-950">{{ $saved }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-navy-500">By</dt><dd class="text-right font-semibold text-navy-950">{{ $version->user?->name ?? 'The first draft' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-navy-500">“Last updated” shown</dt><dd class="text-right font-semibold text-navy-950">{{ $version->updated_on->format('F j, Y') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-navy-500">On the website</dt><dd class="text-right">@if ($isCurrent)<x-admin.pill tone="success">Yes — the current text</x-admin.pill>@else<x-admin.pill tone="muted">No — an earlier text</x-admin.pill>@endif</dd></div>
                </dl>
                <p class="mt-4 text-xs text-navy-500">Placeholders such as {email} show today’s details here. Versions are never changed or deleted.</p>
            </x-admin.card>
        </div>
    </div>
@endsection
