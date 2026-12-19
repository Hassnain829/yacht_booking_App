{{--
    A legal page (10.C.5): Terms of Service, Privacy Policy or the Cancellation Policy, as saved in Admin → Website →
    Legal pages (LegalPageController / LegalPageService; the text is safe Markdown rendered by LegalMarkdown).
    `preview` = the admin's unsaved text, opened from the editor in a new tab (noindex, with a bar saying so).
--}}
@extends('layouts.app', ['title' => $meta['label'], 'description' => $meta['description'], 'page' => 'legal', 'robots' => $preview ? 'noindex, nofollow' : null])

@section('content')
    <x-legal-page :crumb="$meta['label']" :image="$meta['image']" :updated="$content['updated_on']" :toc="$rendered['toc']" :intro="$content['intro']">
        <x-slot:heading>{{ \App\Services\SiteContentService::accent($content['heading']) }}</x-slot:heading>
        {{ $rendered['html'] }}
    </x-legal-page>

    @if ($preview)
        <div class="fixed inset-x-0 bottom-0 z-50 border-t border-amber-200 bg-amber-50/95 px-4 py-3 text-sm font-semibold text-amber-900 shadow-[0_-6px_20px_rgba(7,17,30,0.12)] backdrop-blur" role="status">
            <div class="container flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-center">
                <i data-lucide="eye" class="h-4 w-4 shrink-0"></i>
                <span><strong>Preview</strong> — this text isn’t saved yet. Close this tab and press Save changes in the editor to put it on the website.</span>
            </div>
        </div>
    @endif
@endsection
