@extends('layouts.admin', ['title' => 'Home page', 'active' => 'website-home'])

{{--
    Admin → Website → Home page (10.C.3; Admin\WebsiteContentController, SiteContentService): the home page's copy,
    section by section, in the page's own order. One Save for everything. Lengths are the design's (live counters);
    the lists have the design's fixed number of places. Reviews, FAQs and the gallery have their own screens.
--}}
@php
    $L = App\Http\Requests\Admin\HomePageRequest::LIMITS;
    $url = fn (?string $path) => App\Services\SiteContentService::imageUrl($path);
    $sections = [
        'sec-hero' => 'Hero', 'sec-numbers' => 'Numbers & trusted by', 'sec-tiles' => 'Experience tiles', 'sec-occasions' => 'Occasions',
        'sec-why' => 'Why us', 'sec-steps' => 'How it works', 'sec-cta' => 'Closing call to action',
    ];
    $stars = 'Put the words shown in gold italics between stars, e.g. *on the water*.';
    $place = 'rounded-2xl bg-navy-50/60 p-4 ring-1 ring-navy-100 sm:p-5';
    $placeTitle = 'mb-4 flex items-center gap-2 text-xs font-bold uppercase tracking-[0.15em] text-navy-500';
    $placeLabel = 'flex items-center gap-2 text-xs font-bold uppercase tracking-[0.15em] text-navy-500';
@endphp

@section('content')
    <x-admin.page-header title="Home page" description="The words and photos on the home page, section by section. Boats, reviews, questions and the photo gallery have their own screens." />

    <x-admin.guide class="mt-6" :steps="[
        'Each card is one section of the home page, in the order guests see it. Change what you need, then press Save changes once.',
        'Headings show some words in gold italics: put those words between stars, like *on the water*.',
        'The counters under the fields are the space each place has in the design. Text that fits keeps the page looking right on phones too.',
        'A tile or an occasion opens its experience. Choose “None” to hide that place; a hidden or deleted experience hides it by itself.',
    ]" />

    <form method="POST" action="{{ route('admin.website.home.update') }}" enctype="multipart/form-data" class="mt-6 grid gap-6 lg:grid-cols-3">
        @csrf
        @method('PUT')

        <div class="min-w-0 space-y-6 lg:col-span-2">
            <x-admin.card title="Hero — the top of the page" id="sec-hero" class="scroll-mt-24">
                <div class="space-y-5">
                    <x-form.input name="hero_badge" label="Small badge" :value="$home['hero_badge']" required :maxlength="$L['hero_badge']" data-counter hint="The pill above the big heading." />
                    <x-form.input name="hero_title" label="Big heading" :value="$home['hero_title']" required :maxlength="$L['hero_title']" data-counter :hint="$stars.' The gold words start on a new line on bigger screens.'" />
                    <x-form.textarea name="hero_text" label="Text under the heading" :value="$home['hero_text']" rows="3" required :maxlength="$L['hero_text']" data-counter />
                </div>
            </x-admin.card>

            <x-admin.card title="Numbers & trusted by" id="sec-numbers" class="scroll-mt-24">
                <p class="mb-4 text-sm text-navy-500">Four numbers next to the rating, counting up as they come into view. Use numbers you can stand behind.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($home['stats'] as $i => $stat)
                        <div class="{{ $place }}">
                            <p class="{{ $placeTitle }}">Number {{ $i + 1 }}</p>
                            <div class="grid grid-cols-[minmax(0,1fr)_5rem] gap-3">
                                <x-form.input :name="'stats['.$i.'][value]'" label="Number" type="number" :value="$stat['value']" required min="0" max="999999" />
                                <x-form.input :name="'stats['.$i.'][suffix]'" label="After it" :value="$stat['suffix']" :maxlength="$L['stats.suffix']" placeholder="K+" />
                            </div>
                            <x-form.input :name="'stats['.$i.'][label]'" label="Label" :value="$stat['label']" required :maxlength="$L['stats.label']" data-counter class="mt-3" />
                        </div>
                    @endforeach
                </div>
                <x-form.textarea name="trusted_by_text" label="“Trusted by Chicago teams”" :value="implode(PHP_EOL, $home['trusted_by'])" rows="5" maxlength="1000"
                    :data-counter-lines="App\Http\Requests\Admin\HomePageRequest::TRUSTED_MAX" :data-counter-line-max="$L['trusted_by']" class="mt-5"
                    hint="Company names that scroll under the numbers, one a line. Only clients who agreed to be named. Leave empty to hide the strip." />
            </x-admin.card>

            <x-admin.card title="Experience tiles" id="sec-tiles" class="scroll-mt-24">
                <div class="space-y-5">
                    <x-form.input name="experiences_title" label="Section heading" :value="$home['experiences_title']" required :maxlength="$L['experiences_title']" data-counter :hint="$stars" />
                    <x-form.textarea name="experiences_text" label="Text under the heading" :value="$home['experiences_text']" rows="2" required :maxlength="$L['experiences_text']" data-counter />
                </div>
                <div class="mt-6 space-y-4">
                    @foreach ($home['tiles'] as $i => $tile)
                        <div class="{{ $place }}">
                            <p class="{{ $placeTitle }}"><span class="grid h-6 w-6 place-items-center rounded-full bg-navy-950 text-[11px] text-brass-300">{{ $i + 1 }}</span>Tile {{ $i + 1 }}</p>
                            <div class="grid gap-4 sm:grid-cols-[9rem_minmax(0,1fr)]">
                                <img src="{{ $url($tile['image']) }}" alt="" class="aspect-[3/4] w-full max-w-[9rem] rounded-xl object-cover ring-1 ring-navy-100">
                                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                                    <x-form.select :name="'tiles['.$i.'][experience]'" label="Opens the experience" :options="$experiences" :value="$tile['experience']" placeholder="None — hide this tile" class="sm:col-span-2" />
                                    <x-form.input :name="'tiles['.$i.'][label]'" label="Small label" :value="$tile['label']" required :maxlength="$L['tiles.label']" data-counter placeholder="Swim & Party" />
                                    <x-form.input :name="'tiles['.$i.'][title]'" label="Title" :value="$tile['title']" required :maxlength="$L['tiles.title']" data-counter />
                                    <x-form.input :name="'tiles['.$i.'][text]'" label="One line" :value="$tile['text']" required :maxlength="$L['tiles.text']" data-counter class="sm:col-span-2" />
                                    <x-form.file :name="'tiles['.$i.'][photo]'" label="Replace the photo" hint="A tall photo, at least {{ implode(' × ', App\Http\Requests\Admin\HomePageRequest::TILE_MIN) }} px." />
                                    <x-form.input :name="'tiles['.$i.'][alt]'" label="Photo description" :value="$tile['alt']" required :maxlength="$L['tiles.alt']" data-counter hint="For people who can't see it, and for Google." />
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-admin.card>

            <x-admin.card title="Occasions" id="sec-occasions" class="scroll-mt-24">
                <div class="space-y-5">
                    <x-form.input name="occasions_title" label="Heading" :value="$home['occasions_title']" required :maxlength="$L['occasions_title']" data-counter :hint="$stars" />
                    <x-form.textarea name="occasions_text" label="Text under the heading" :value="$home['occasions_text']" rows="2" required :maxlength="$L['occasions_text']" data-counter />
                </div>
                <p class="mt-6 text-sm text-navy-500">Numbered rows; each shows its experience's name, your line, and its photo when the row is hovered.</p>
                <div class="mt-3 space-y-4">
                    @foreach ($home['occasions'] as $i => $occasion)
                        <div class="{{ $place }}">
                            <p class="{{ $placeTitle }}"><span class="font-display text-lg text-navy-400">{{ sprintf('%02d', $i + 1) }}</span>Row {{ $i + 1 }}</p>
                            <div class="grid gap-4 sm:grid-cols-[9rem_minmax(0,1fr)]">
                                <img src="{{ $url($occasion['image']) }}" alt="" class="aspect-[4/3] w-full max-w-[9rem] rounded-xl object-cover ring-1 ring-navy-100">
                                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                                    <x-form.select :name="'occasions['.$i.'][experience]'" label="Experience" :options="$experiences" :value="$occasion['experience']" placeholder="None — hide this row" />
                                    <x-form.file :name="'occasions['.$i.'][photo]'" label="Replace the photo" hint="A wide photo, at least {{ implode(' × ', App\Http\Requests\Admin\HomePageRequest::OCCASION_MIN) }} px." />
                                    <x-form.input :name="'occasions['.$i.'][text]'" label="One line" :value="$occasion['text']" required :maxlength="$L['occasions.text']" data-counter class="sm:col-span-2" />
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-admin.card>

            <x-admin.card title="Why us" id="sec-why" class="scroll-mt-24">
                <div class="space-y-5">
                    <x-form.input name="why_title" label="Heading" :value="$home['why_title']" required :maxlength="$L['why_title']" data-counter :hint="$stars" />
                    <x-form.textarea name="why_text" label="Text under the heading" :value="$home['why_text']" rows="3" required :maxlength="$L['why_text']" data-counter />
                </div>
                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    @foreach ($home['why'] as $i => $item)
                        <div class="{{ $place }} space-y-3">
                            <p class="{{ $placeLabel }}">Reason {{ $i + 1 }}</p>
                            <x-form.select :name="'why['.$i.'][icon]'" label="Icon" :options="$icons" :value="$item['icon']" required />
                            <x-form.input :name="'why['.$i.'][title]'" label="Title" :value="$item['title']" required :maxlength="$L['why.title']" data-counter />
                            <x-form.textarea :name="'why['.$i.'][text]'" label="Text" :value="$item['text']" rows="3" required :maxlength="$L['why.text']" data-counter />
                        </div>
                    @endforeach
                </div>
            </x-admin.card>

            <x-admin.card title="How it works" id="sec-steps" class="scroll-mt-24">
                <div class="space-y-5">
                    <x-form.input name="steps_title" label="Heading" :value="$home['steps_title']" required :maxlength="$L['steps_title']" data-counter :hint="$stars" />
                    <x-form.input name="steps_text" label="Text under the heading" :value="$home['steps_text']" required :maxlength="$L['steps_text']" data-counter />
                </div>
                <p class="mt-6 text-sm text-navy-500">Three steps. Each card keeps its picture of the step (search, times, booked), so keep each step about the same thing.</p>
                <div class="mt-3 grid gap-4 md:grid-cols-3">
                    @foreach ($home['steps'] as $i => $step)
                        <div class="{{ $place }} space-y-3">
                            <p class="{{ $placeLabel }}">Step {{ $i + 1 }} · {{ ['search', 'pick a time', 'book & sail'][$i] }}</p>
                            <x-form.input :name="'steps['.$i.'][title]'" label="Title" :value="$step['title']" required :maxlength="$L['steps.title']" data-counter />
                            <x-form.textarea :name="'steps['.$i.'][text]'" label="Text" :value="$step['text']" rows="4" required :maxlength="$L['steps.text']" data-counter />
                        </div>
                    @endforeach
                </div>
            </x-admin.card>

            <x-admin.card title="Closing call to action" id="sec-cta" class="scroll-mt-24">
                <div class="space-y-5">
                    <x-form.input name="cta_badge" label="Small badge" :value="$home['cta_badge']" required :maxlength="$L['cta_badge']" data-counter />
                    <x-form.input name="cta_title" label="Heading" :value="$home['cta_title']" required :maxlength="$L['cta_title']" data-counter :hint="$stars" />
                    <x-form.textarea name="cta_text" label="Text" :value="$home['cta_text']" rows="2" required :maxlength="$L['cta_text']" data-counter />
                </div>
            </x-admin.card>
        </div>

        <x-admin.form-aside>
            <x-admin.card title="On this page">
                <ul class="space-y-1 text-sm">
                    @foreach ($sections as $anchor => $label)
                        <li><a href="#{{ $anchor }}" class="flex items-center gap-2 rounded-lg px-2 py-1.5 font-semibold text-navy-700 hover:bg-navy-50 hover:text-navy-950"><span class="h-1.5 w-1.5 rounded-full bg-brass-400" aria-hidden="true"></span>{{ $label }}</a></li>
                    @endforeach
                </ul>
                <p class="mt-4 border-t border-navy-100 pt-4 text-xs leading-relaxed text-navy-500">Elsewhere on the home page: <a href="{{ route('admin.reviews.index') }}" class="font-semibold text-navy-800 underline">Reviews</a>, <a href="{{ route('admin.faqs.index') }}" class="font-semibold text-navy-800 underline">FAQs</a>, <a href="{{ route('admin.gallery.index') }}" class="font-semibold text-navy-800 underline">Gallery</a> and the boats (<a href="{{ route('admin.boats.index') }}" class="font-semibold text-navy-800 underline">Boats → featured</a>).</p>
            </x-admin.card>

            <x-admin.on-website :link="route('home')" note="A tile or row whose experience is hidden or deleted is left out by itself." :places="[
                ['house', 'Home page', 'Everything on this screen, in this order, from the top of the page to the closing call to action.'],
            ]" />

            <x-admin.form-actions submit="Save changes" :cancel="route('admin.dashboard')" />
        </x-admin.form-aside>

        <x-admin.form-bar submit="Save changes" :cancel="route('admin.dashboard')" />
    </form>
@endsection
