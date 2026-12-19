@extends('layouts.admin', ['title' => 'Gallery', 'active' => 'gallery'])

{{-- Admin → Website → Gallery (10.C.4; Admin\GalleryPhotoController): the home page's "Moments from the water". --}}
@php
    $shown = $photos->where('is_active', true)->values();
    $max = App\Models\GalleryPhoto::SHOWN_MAX;
@endphp

@section('content')
    <x-admin.page-header title="Gallery" description="The photos in “Moments from the water” on the home page.">
        <x-slot:actions>
            <x-button :href="route('admin.gallery.create')" variant="dark" icon-left="plus">Add a photo</x-button>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.guide class="mt-6" :steps="[
        'The home page shows the first '.$max.' shown photos, in order (lower numbers first). The first is shown large; the third is tall.',
        'Use your own photos, or photos you have the right to use — never pictures found online. Wide photos at least 1200 × 800 px work best.',
        'Describe each photo in a few words (for people who can’t see it, and for Google). A caption is optional and shows when the photo is hovered.',
        'Hide a photo to keep it for later. With none shown, the home page leaves the gallery out.',
    ]" />

    @if ($shown->count() > $max)
        <p class="mt-6 flex items-start gap-2 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200"><i data-lucide="triangle-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>{{ $shown->count() }} photos are shown, but the home page has room for {{ $max }}: the ones after number {{ $max }} below don't appear. Hide some, or change the order.</p>
    @endif

    @if ($photos->isEmpty())
        <div class="mt-6 rounded-2xl border-2 border-dashed border-navy-200 bg-white">
            <x-admin.empty-state icon="images" title="No photos yet" text="Add a few moments from your trips. Until you do, the home page leaves the gallery out." action="Add the first photo" :url="route('admin.gallery.create')" />
        </div>
    @else
        <ul class="mt-6 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
            @foreach ($photos as $photo)
                @php
                    $position = $photo->is_active ? $shown->search(fn ($p) => $p->is($photo)) + 1 : null;
                @endphp
                <li>
                    <a href="{{ route('admin.gallery.edit', $photo) }}" class="group block overflow-hidden rounded-2xl bg-white shadow-xs ring-1 ring-navy-100 transition hover:-translate-y-0.5 hover:shadow-card">
                        <span class="relative block aspect-[4/3] overflow-hidden bg-navy-50">
                            <img src="{{ $photo->url() }}" alt="{{ $photo->alt }}" loading="lazy" @class(['h-full w-full object-cover transition duration-500 group-hover:scale-105', 'opacity-40 grayscale' => ! $photo->is_active || $position > $max])>
                            <span class="absolute left-3 top-3">
                                @if ($position && $position <= $max)
                                    <x-admin.pill tone="success">On the site · {{ $position }}</x-admin.pill>
                                @elseif ($position)
                                    <x-admin.pill tone="warning">No room · {{ $position }}</x-admin.pill>
                                @else
                                    <x-admin.pill tone="muted">Hidden</x-admin.pill>
                                @endif
                            </span>
                        </span>
                        <span class="block p-3">
                            <span class="block truncate text-sm font-bold text-navy-950">{{ $photo->caption ?: 'No caption' }}</span>
                            <span class="mt-0.5 block truncate text-xs text-navy-500">{{ $photo->alt }}</span>
                            <span class="mt-1 block text-[11px] font-semibold text-navy-400">Order {{ $photo->sort }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
