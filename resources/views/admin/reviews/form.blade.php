@extends('layouts.admin', ['title' => $review->exists ? $review->name.'’s review' : 'Add a review', 'active' => 'reviews'])

{{-- Add or edit a guest review (10.C.2): one card on the home page's carousel. --}}
@php
    $editing = $review->exists;
    $stars = [5 => '★★★★★ 5 stars', 4 => '★★★★ 4 stars', 3 => '★★★ 3 stars', 2 => '★★ 2 stars', 1 => '★ 1 star'];
@endphp

@section('content')
    <x-admin.page-header :title="$editing ? $review->name.'’s review' : 'Add a review'" :back="['All reviews', route('admin.reviews.index')]"
        description="One card on the home page's reviews carousel: the stars, the guest's words, their name and the trip." />

    <form method="POST" action="{{ $editing ? route('admin.reviews.update', $review) : route('admin.reviews.store') }}" class="mt-6 grid gap-6 lg:grid-cols-3">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="min-w-0 space-y-6 lg:col-span-2">
            <x-admin.card title="The review">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-form.input name="name" label="Guest's name" :value="$review->name" required :maxlength="App\Http\Requests\Admin\ReviewRequest::NAME_MAX" data-counter placeholder="e.g. Daniel R." hint="A first name and an initial is enough." />
                    <x-form.select name="rating" label="Stars" :options="$stars" :value="$review->rating" required />
                    <x-form.input name="trip" label="Their trip" :value="$review->trip" :maxlength="App\Http\Requests\Admin\ReviewRequest::TRIP_MAX" data-counter placeholder="e.g. Birthday · Playpen Swim Party" hint="The occasion and / or the experience, under the name." class="sm:col-span-2" />
                    <x-form.textarea name="quote" label="What they said" :value="$review->quote" rows="5" required :maxlength="App\Http\Requests\Admin\ReviewRequest::QUOTE_MAX" data-counter placeholder="Booked The Azure for my wife's 40th and it was flawless…" hint="Their own words, without the quotation marks (the site adds them)." class="sm:col-span-2" />
                </div>
            </x-admin.card>
        </div>

        <x-admin.form-aside>
            <x-admin.card title="On the site">
                <div class="space-y-5">
                    <x-form.checkbox name="is_active" hidden-zero :checked="$review->is_active">Show this review<span class="block text-xs text-navy-500">Hidden reviews are kept here but show nowhere.</span></x-form.checkbox>
                    <x-form.input name="sort" label="Order" type="number" :value="$review->sort" required min="0" max="9999" hint="Lower numbers come first in the carousel." />
                </div>
            </x-admin.card>

            <x-admin.on-website note="Hidden, it shows nowhere." :link="route('home')" :places="[
                ['house', 'Home page', 'A card in the “Loved by … happy crews” carousel: the stars, the words, the name (and its initials) and the trip.'],
            ]" />

            <x-admin.form-actions :submit="$editing ? 'Save changes' : 'Add review'" :cancel="route('admin.reviews.index')" />

            @if ($editing)
                <x-admin.card title="Delete">
                    <p class="text-sm leading-relaxed text-navy-600">Deleting removes the review for good. To keep it for later, untick “Show this review” instead.</p>
                    <button type="button" data-open-modal="destroy-record" class="mt-4 inline-flex items-center gap-2 rounded-full border border-red-200 px-5 py-2.5 text-sm font-bold text-red-700 transition hover:bg-red-50"><i data-lucide="trash-2" class="h-4 w-4"></i>Delete review</button>
                </x-admin.card>
            @endif
        </x-admin.form-aside>

        <x-admin.form-bar :submit="$editing ? 'Save changes' : 'Add review'" :cancel="route('admin.reviews.index')" />
    </form>

    @if ($editing)
        @push('modals')
            <x-admin.modal id="destroy-record" :title="'Delete '.$review->name.'’s review'" :open="old('dialog') === 'destroy-record' && $errors->getBag('sensitive')->any()">
                <x-admin.sensitive-form id="destroy-record" :action="route('admin.reviews.destroy', $review)" method="DELETE" submit="Delete" danger />
            </x-admin.modal>
        @endpush
    @endif
@endsection
