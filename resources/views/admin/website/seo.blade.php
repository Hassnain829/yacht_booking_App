@extends('layouts.admin', ['title' => 'Search & sharing', 'active' => 'website-seo', 'page' => 'admin-seo'])

{{--
    Admin → Website → Search & sharing (10.D; Admin\WebsiteContentController::seo, App\Support\Seo): each public page's
    title and description in search results — with a live preview of how Google shows it —, the share photo apps show
    with a link, and the Google Search Console code. One Save for everything.
--}}
@php
    $domain = site('domain');
    $sharePreview = App\Services\SiteContentService::imageUrl($saved['share_image']);
    $homeTitle = App\Support\Seo::fullTitle(str_replace('{business}', $business, $saved['home_title']), true);
@endphp

@section('content')
    <x-admin.page-header title="Search & sharing" description="How the website looks in Google and other search engines, and when someone shares a link." />

    <x-admin.guide class="mt-6" :steps="[
        'Each card is one page. The title is the blue line in Google, the description the grey text under it — the preview shows how it reads.',
        'Write for people searching: what the page offers and where (Chicago, Lake Michigan). Each page should have its own words.',
        'The business name is added to every title for you. Write {business} in a description where its name should go.',
        'The share photo is the picture WhatsApp, Facebook, iMessage and others show with a link to the site. A boat’s page shows the boat’s cover photo instead.',
        'Search engines read the change on their next visit (usually days, not minutes). Boat pages take their words from the boat; legal pages from Legal pages.',
    ]" />

    <form method="POST" action="{{ route('admin.website.seo.update') }}" enctype="multipart/form-data" class="mt-6 grid gap-6 lg:grid-cols-3" data-seo-form data-business="{{ $business }}" data-separator="{{ App\Support\Seo::SEPARATOR }}">
        @csrf
        @method('PUT')

        <div class="min-w-0 space-y-6 lg:col-span-2">
            @foreach ($pages as $key => $page)
                <x-admin.card :title="$page['label']" :id="'seo-'.$key" class="scroll-mt-24">
                    <div class="space-y-5" data-seo-card data-home="{{ $key === 'home' ? '1' : '0' }}">
                        <x-form.input :name="'pages['.$key.'][title]'" label="Title" :value="$saved[$key.'_title']" required :maxlength="App\Support\Seo::TITLE_MAX" data-counter data-seo-title
                                      :hint="$key === 'home' ? 'Shown after the business name: “'.$business.' — your words”.' : 'The business name is added after it: “your words — '.$business.'”.'" />
                        <x-form.textarea :name="'pages['.$key.'][description]'" label="Description" :value="$saved[$key.'_description']" rows="3" required minlength="50" :maxlength="App\Support\Seo::DESCRIPTION_MAX" data-counter data-seo-description
                                         hint="One or two sentences, 50–160 characters. {business} = the business name." />

                        {{-- How Google shows it: filled on the server, kept in step while typing (pages/admin-seo.js). --}}
                        <figure class="rounded-xl border border-navy-100 bg-white p-4" aria-label="Search result preview">
                            <figcaption class="mb-3 text-[11px] font-bold uppercase tracking-[0.15em] text-navy-400">In Google</figcaption>
                            <div class="flex items-center gap-2.5">
                                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-navy-950"><img src="{{ asset('favicon.svg') }}" alt="" class="h-4 w-4"></span>
                                <span class="min-w-0 leading-tight">
                                    <span class="block truncate text-sm text-[#202124]">{{ $business }}</span>
                                    <span class="block truncate text-xs text-[#4d5156]">{{ $domain }}{{ $page['path'] !== '' ? ' › '.str_replace('/', ' › ', $page['path']) : '' }}</span>
                                </span>
                            </div>
                            <p class="mt-2 line-clamp-1 text-lg leading-snug text-[#1a0dab]" data-seo-preview-title>{{ App\Support\Seo::fullTitle(str_replace('{business}', $business, $saved[$key.'_title']), $key === 'home') }}</p>
                            <p class="mt-1 line-clamp-2 text-sm leading-relaxed text-[#4d5156]" data-seo-preview-description>{{ str_replace('{business}', $business, $saved[$key.'_description']) }}</p>
                        </figure>
                        <a href="{{ $page['url'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-sm font-bold text-brass-600 hover:text-brass-700">Open the page <i data-lucide="external-link" class="h-3.5 w-3.5"></i></a>
                    </div>
                </x-admin.card>
            @endforeach

            <x-admin.card title="Share photo" id="seo-share" class="scroll-mt-24">
                <div class="grid gap-6 md:grid-cols-2">
                    {{-- How a shared link looks (a chat app's preview card). --}}
                    <figure class="overflow-hidden rounded-xl border border-navy-100 bg-shell">
                        <img src="{{ $sharePreview }}" alt="The current share photo" class="aspect-[1200/630] w-full object-cover">
                        <figcaption class="px-4 py-3">
                            <span class="block text-[11px] uppercase tracking-wide text-navy-400">{{ $domain }}</span>
                            <span class="mt-0.5 block truncate text-sm font-bold text-navy-950">{{ $homeTitle }}</span>
                        </figcaption>
                    </figure>
                    <div class="space-y-3">
                        <p class="text-sm leading-relaxed text-navy-600">The picture apps show when someone shares a link to the site (except a boat’s page, which shows the boat). It is cropped to 1200 × 630 from the middle.</p>
                        <x-form.file name="share_photo" label="Replace the photo" :hint="'A wide photo, at least '.implode(' × ', App\Services\MediaService::SHARE_SIZE).' px. JPG, PNG or WEBP. Use a photo you own or have a licence for.'" />
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card title="Google Search Console" id="seo-google" class="scroll-mt-24">
                <div class="space-y-4">
                    <p class="text-sm leading-relaxed text-navy-600">Search Console shows how people find the site on Google and lets you send the sitemap. To prove the site is yours, choose <strong class="font-bold text-navy-900">HTML tag</strong> there and paste only the code — the part between <code class="rounded bg-shell px-1 font-mono text-xs">content="</code> and <code class="rounded bg-shell px-1 font-mono text-xs">"</code>.</p>
                    <x-form.input name="google_verification" label="Verification code" :value="$saved['google_verification']" :maxlength="App\Http\Requests\Admin\SeoRequest::VERIFICATION_MAX" autocomplete="off" spellcheck="false" class="[&_input]:font-mono" hint="Leave empty if you don't use Search Console." />
                    <p class="text-xs text-navy-500">Sitemap for Search Console: <a href="{{ route('sitemap') }}" target="_blank" rel="noopener" class="font-mono font-semibold text-brass-700 hover:text-brass-800">{{ route('sitemap') }}</a></p>
                </div>
            </x-admin.card>
        </div>

        <x-admin.form-aside>
            <x-admin.card title="On this screen">
                <ul class="space-y-1 text-sm">
                    @foreach ([...collect($pages)->map(fn ($page, $key) => ['seo-'.$key, $page['label']])->values()->all(), ['seo-share', 'Share photo'], ['seo-google', 'Google Search Console']] as [$anchor, $label])
                        <li><a href="#{{ $anchor }}" class="flex items-center gap-2 rounded-lg px-2 py-1.5 font-semibold text-navy-700 hover:bg-navy-50 hover:text-navy-950"><span class="h-1.5 w-1.5 rounded-full bg-brass-400" aria-hidden="true"></span>{{ $label }}</a></li>
                    @endforeach
                </ul>
            </x-admin.card>

            <x-admin.on-website :places="[
                ['search', 'Search results', 'Google, Bing and others: each page’s title and description.'],
                ['share-2', 'Shared links', 'WhatsApp, Facebook, iMessage, LinkedIn…: the title, the description and the share photo.'],
                ['monitor', 'Browser tabs', 'The page’s title.'],
            ]" note="Boat pages use the boat’s name and short description (Boats); the legal pages their heading and line (Legal pages)." />

            <x-admin.form-actions submit="Save changes" :cancel="route('admin.dashboard')" />
        </x-admin.form-aside>

        <x-admin.form-bar submit="Save changes" :cancel="route('admin.dashboard')" />
    </form>
@endsection
