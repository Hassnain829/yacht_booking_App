@extends('layouts.admin', ['title' => $photo->exists ? 'Edit a photo' : 'Add a photo', 'active' => 'gallery'])

{{-- Add or edit a gallery photo (10.C.4): one photo in the home page's "Moments from the water". --}}
@php
    $editing = $photo->exists;
    $min = implode(' × ', App\Http\Requests\Admin\GalleryPhotoRequest::IMAGE_MIN);
@endphp

@section('content')
    <x-admin.page-header :title="$editing ? 'Edit a photo' : 'Add a photo'" :back="['All photos', route('admin.gallery.index')]"
        description="One photo in “Moments from the water” on the home page." />

    <form method="POST" action="{{ $editing ? route('admin.gallery.update', $photo) : route('admin.gallery.store') }}" enctype="multipart/form-data" class="mt-6 grid gap-6 lg:grid-cols-3">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="min-w-0 space-y-6 lg:col-span-2">
            <x-admin.card title="The photo">
                <div class="space-y-5">
                    <x-form.file name="image" :label="$editing ? 'Replace the photo' : 'Photo'" :preview="$editing ? $photo->url() : null" :preview-alt="$photo->alt ?? ''"
                        hint="JPG, PNG or WEBP, at least {{ $min }} px. Your own photos, or ones you have the right to use." :required="! $editing" />
                    <x-form.input name="alt" label="Description" :value="$photo->alt" required :maxlength="App\Http\Requests\Admin\GalleryPhotoRequest::ALT_MAX" data-counter placeholder="e.g. The Chicago skyline at dusk from Lake Michigan" hint="What the photo shows, for people who can't see it and for Google." />
                    <x-form.input name="caption" label="Caption (optional)" :value="$photo->caption" :maxlength="App\Http\Requests\Admin\GalleryPhotoRequest::CAPTION_MAX" data-counter placeholder="e.g. Skyline at dusk" hint="A few words shown on the photo when it is hovered." />
                </div>
            </x-admin.card>
        </div>

        <x-admin.form-aside>
            <x-admin.card title="On the site">
                <div class="space-y-5">
                    <x-form.checkbox name="is_active" hidden-zero :checked="$photo->is_active">Show this photo<span class="block text-xs text-navy-500">Hidden photos are kept here but show nowhere.</span></x-form.checkbox>
                    <x-form.input name="sort" label="Order" type="number" :value="$photo->sort" required min="0" max="9999" hint="Lower numbers come first. The first photo is shown large." />
                </div>
            </x-admin.card>

            <x-admin.on-website :link="route('home')" note="Hidden, or after the first {{ App\Models\GalleryPhoto::SHOWN_MAX }} shown, it shows nowhere." :places="[
                ['house', 'Home page', 'In “Moments from the water”: the photo, opening large when clicked, with its caption on hover.'],
            ]" />

            <x-admin.form-actions :submit="$editing ? 'Save changes' : 'Add photo'" :cancel="route('admin.gallery.index')" />

            @if ($editing)
                <x-admin.card title="Delete">
                    <p class="text-sm leading-relaxed text-navy-600">Deleting removes the photo for good. To keep it for later, untick “Show this photo” instead.</p>
                    <button type="button" data-open-modal="destroy-record" class="mt-4 inline-flex items-center gap-2 rounded-full border border-red-200 px-5 py-2.5 text-sm font-bold text-red-700 transition hover:bg-red-50"><i data-lucide="trash-2" class="h-4 w-4"></i>Delete photo</button>
                </x-admin.card>
            @endif
        </x-admin.form-aside>

        <x-admin.form-bar :submit="$editing ? 'Save changes' : 'Add photo'" :cancel="route('admin.gallery.index')" />
    </form>

    @if ($editing)
        @push('modals')
            <x-admin.modal id="destroy-record" title="Delete this photo" :open="old('dialog') === 'destroy-record' && $errors->getBag('sensitive')->any()">
                <x-admin.sensitive-form id="destroy-record" :action="route('admin.gallery.destroy', $photo)" method="DELETE" submit="Delete" danger />
            </x-admin.modal>
        @endpush
    @endif
@endsection
