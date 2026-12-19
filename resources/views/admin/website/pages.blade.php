@extends('layouts.admin', ['title' => 'Pages', 'active' => 'website-pages'])

{{--
    Admin → Website → Pages (10.C.4; Admin\WebsiteContentController, SiteContentService): the About page's copy and
    the Experiences and Contact pages' titles and intros. One Save for everything. The captains (About → crew) and the
    harbors come from their own screens; experiences and their texts from Catalog → Experiences.
--}}
@php
    $L = App\Http\Requests\Admin\PageCopyRequest::LIMITS;
    $about = $copy['about'];
    $stars = 'Put the words shown in gold italics between stars, e.g. *at your service*.';
    $place = 'rounded-2xl bg-navy-50/60 p-4 ring-1 ring-navy-100 sm:p-5';
    $placeLabel = 'flex items-center gap-2 text-xs font-bold uppercase tracking-[0.15em] text-navy-500';
    $sections = ['sec-about-hero' => 'About · top', 'sec-about-story' => 'About · our story', 'sec-about-promises' => 'About · promises', 'sec-about-cta' => 'About · closing', 'sec-experiences' => 'Experiences · top', 'sec-contact' => 'Contact · top'];
@endphp

@section('content')
    <x-admin.page-header title="Pages" description="The words on the About page and the top of the Experiences and Contact pages." />

    <x-admin.guide class="mt-6" :steps="[
        'Each card is one part of a page. Change what you need, then press Save changes once.',
        'Headings show some words in gold italics: put those words between stars, like *at your service*.',
        'In the About story, write {harbors} where the live number of harbors should go — it reads “four Chicago harbors” and follows Admin → Harbors.',
        'The captains on the About page come from Admin → Captains, the harbors from Admin → Harbors, and each experience’s own text from Catalog → Experiences.',
    ]" />

    <form method="POST" action="{{ route('admin.website.pages.update') }}" class="mt-6 grid gap-6 lg:grid-cols-3">
        @csrf
        @method('PUT')

        <div class="min-w-0 space-y-6 lg:col-span-2">
            <x-admin.card title="About · the top of the page" id="sec-about-hero" class="scroll-mt-24">
                <div class="space-y-5">
                    <x-form.input name="about[hero_title]" label="Big heading" :value="$about['hero_title']" required :maxlength="$L['about']['hero_title']" data-counter :hint="$stars" />
                    <x-form.textarea name="about[hero_text]" label="Text under it" :value="$about['hero_text']" rows="2" required :maxlength="$L['about']['hero_text']" data-counter />
                </div>
            </x-admin.card>

            <x-admin.card title="About · our story" id="sec-about-story" class="scroll-mt-24">
                <div class="space-y-5">
                    <x-form.input name="about[story_title]" label="Heading" :value="$about['story_title']" required :maxlength="$L['about']['story_title']" data-counter :hint="$stars" />
                    <x-form.textarea name="about[story_1]" label="First paragraph" :value="$about['story_1']" rows="4" required :maxlength="$L['about']['story_1']" data-counter />
                    <x-form.textarea name="about[story_2]" label="Second paragraph" :value="$about['story_2']" rows="4" :maxlength="$L['about']['story_2']" data-counter hint="Write {harbors} for the live harbor count. Leave empty for one paragraph." />
                    <x-form.input name="about[since_year]" label="“On the water since” (year)" type="number" :value="$about['since_year']" required min="1950" :max="now()->year" class="sm:max-w-[12rem]" hint="The gold badge on the story photo." />
                </div>
            </x-admin.card>

            <x-admin.card title="About · what we stand for" id="sec-about-promises" class="scroll-mt-24">
                <div class="space-y-5">
                    <x-form.input name="about[promises_title]" label="Heading" :value="$about['promises_title']" required :maxlength="$L['about']['promises_title']" data-counter :hint="$stars" />
                    <x-form.input name="about[promises_text]" label="Text beside it" :value="$about['promises_text']" required :maxlength="$L['about']['promises_text']" data-counter />
                </div>
                <div class="mt-6 grid gap-4 md:grid-cols-3">
                    @foreach ($about['promises'] as $i => $promise)
                        <div class="{{ $place }} space-y-3">
                            <p class="{{ $placeLabel }}"><span class="font-display text-lg text-navy-400">{{ sprintf('%02d', $i + 1) }}</span>Promise {{ $i + 1 }}</p>
                            <x-form.input :name="'about[promises]['.$i.'][title]'" label="Title" :value="$promise['title']" required :maxlength="$L['about']['promises.title']" data-counter />
                            <x-form.textarea :name="'about[promises]['.$i.'][text]'" label="Text" :value="$promise['text']" rows="4" required :maxlength="$L['about']['promises.text']" data-counter />
                        </div>
                    @endforeach
                </div>
            </x-admin.card>

            <x-admin.card title="About · closing call to action" id="sec-about-cta" class="scroll-mt-24">
                <div class="space-y-5">
                    <x-form.input name="about[cta_badge]" label="Small badge" :value="$about['cta_badge']" required :maxlength="$L['about']['cta_badge']" data-counter />
                    <x-form.input name="about[cta_title]" label="Heading" :value="$about['cta_title']" required :maxlength="$L['about']['cta_title']" data-counter :hint="$stars" />
                    <x-form.textarea name="about[cta_text]" label="Text" :value="$about['cta_text']" rows="2" required :maxlength="$L['about']['cta_text']" data-counter />
                </div>
            </x-admin.card>

            @foreach (['experiences' => ['sec-experiences', 'Experiences page · the top'], 'contact' => ['sec-contact', 'Contact page · the top']] as $page => [$anchor, $cardTitle])
                <x-admin.card :title="$cardTitle" :id="$anchor" class="scroll-mt-24">
                    <div class="space-y-5">
                        <x-form.input :name="$page.'[hero_title]'" label="Big heading" :value="$copy[$page]['hero_title']" required :maxlength="$L[$page]['hero_title']" data-counter :hint="$stars" />
                        <x-form.textarea :name="$page.'[hero_text]'" label="Text under it" :value="$copy[$page]['hero_text']" rows="3" required :maxlength="$L[$page]['hero_text']" data-counter />
                    </div>
                </x-admin.card>
            @endforeach
        </div>

        <x-admin.form-aside>
            <x-admin.card title="On this screen">
                <ul class="space-y-1 text-sm">
                    @foreach ($sections as $anchor => $label)
                        <li><a href="#{{ $anchor }}" class="flex items-center gap-2 rounded-lg px-2 py-1.5 font-semibold text-navy-700 hover:bg-navy-50 hover:text-navy-950"><span class="h-1.5 w-1.5 rounded-full bg-brass-400" aria-hidden="true"></span>{{ $label }}</a></li>
                    @endforeach
                </ul>
            </x-admin.card>

            <x-admin.on-website :link="route('about')" :places="[
                ['users', 'About page', 'The top, the story (and its year badge), the three promises and the closing call to action.'],
                ['sparkles', 'Experiences page', 'The big heading and the text under it.'],
                ['mail', 'Contact page', 'The big heading and the text under it.'],
            ]" />

            <x-admin.form-actions submit="Save changes" :cancel="route('admin.dashboard')" />
        </x-admin.form-aside>

        <x-admin.form-bar submit="Save changes" :cancel="route('admin.dashboard')" />
    </form>
@endsection
