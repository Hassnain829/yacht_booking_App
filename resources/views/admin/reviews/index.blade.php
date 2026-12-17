@extends('layouts.admin', ['title' => 'Reviews', 'active' => 'reviews'])

{{--
    Admin → Website → Reviews (10.C.2; Admin\ReviewController): the guest reviews on the home page's carousel, in
    order (shown ones first), and the overall rating shown on the home and About pages.
--}}
@php
    $shown = $reviews->where('is_active', true)->count();
@endphp

@section('content')
    <x-admin.page-header title="Reviews" description="What guests said about their trips, on the home page's “Loved by … happy crews” carousel.">
        <x-slot:actions>
            <x-button :href="route('admin.reviews.create')" variant="dark" icon-left="plus">Add a review</x-button>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.guide class="mt-6" :steps="[
        'Add reviews your guests really wrote — from an email, a message or Google — with their permission. Use a first name and an initial (e.g. Daniel R.).',
        'Shown reviews play on the home page in the order below (lower numbers first). About six works best; hide one to keep it for later.',
        'Keep each review short (up to 280 characters) so every card keeps its shape. Shorten long ones without changing what the guest meant.',
        'The overall rating on the right shows on the home and About pages. Use your real average and count, e.g. from your Google reviews.',
    ]" />

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <x-admin.card flush>
            <x-admin.table min="min-w-[40rem]">
                <x-slot:head>
                    <th scope="col">Guest</th>
                    <th scope="col">Review</th>
                    <th scope="col">Shown</th>
                    <th scope="col" class="text-right">Order</th>
                </x-slot:head>
                @forelse ($reviews as $review)
                    <tr data-href="{{ route('admin.reviews.edit', $review) }}">
                        <td class="whitespace-nowrap">
                            <a href="{{ route('admin.reviews.edit', $review) }}" class="font-bold text-navy-950 hover:underline">{{ $review->name }}</a>
                            <span class="mt-0.5 block"><x-stars :rating="$review->rating" size="h-3.5 w-3.5" /></span>
                            @if ($review->trip)<span class="mt-0.5 block text-xs text-navy-500">{{ $review->trip }}</span>@endif
                        </td>
                        <td><span class="line-clamp-2 max-w-[34rem] text-sm text-navy-700">“{{ $review->quote }}”</span></td>
                        <td><x-admin.pill :tone="$review->is_active ? 'success' : 'muted'">{{ $review->is_active ? 'Shown' : 'Hidden' }}</x-admin.pill></td>
                        <td class="text-right text-navy-500">{{ $review->sort }}</td>
                    </tr>
                @empty
                    <x-admin.empty-row colspan="4" icon="star" title="No reviews yet" text="Add what your guests said about their trips. Until you do, the home page leaves the reviews out." action="Add the first review" :url="route('admin.reviews.create')" />
                @endforelse
            </x-admin.table>
        </x-admin.card>

        <div class="min-w-0 space-y-6">
            <x-admin.card title="Overall rating">
                <form method="POST" action="{{ route('admin.reviews.rating') }}" class="space-y-4" data-guard>
                    @csrf
                    @method('PUT')
                    <div class="flex items-center gap-4 rounded-xl bg-navy-50 p-4">
                        <span class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-navy-950 font-display text-xl text-brass-300">{{ number_format($rating['value'], 1) }}</span>
                        <div class="min-w-0">
                            <x-stars :rating="$rating['value']" />
                            <p class="mt-1 text-xs text-navy-600">On the website: “Rated {{ number_format($rating['value'], 1) }}{{ $rating['count'] !== '' ? ' from '.$rating['count'].' guest reviews' : ' by our guests' }}”</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <x-form.input name="rating" label="Average" :value="number_format($rating['value'], 1)" required inputmode="decimal" maxlength="3" placeholder="4.9" hint="1 to 5" />
                        <x-form.input name="rating_count" label="Number of reviews" :value="$rating['count']" maxlength="20" placeholder="1,200+" hint="Leave empty to hide" />
                    </div>
                    <x-button type="submit" variant="dark" class="w-full" icon-left="check">Save rating</x-button>
                </form>
            </x-admin.card>

            <x-admin.on-website note="Hidden reviews show nowhere. With no shown review, the home page leaves the section out." :places="[
                ['house', 'Home page', 'Shown reviews in the “Loved by … happy crews” carousel: the stars, the words, the name and the trip ('.$shown.' shown now).'],
                ['star', 'Home and About pages', 'The overall rating: under the hero (“Rated 4.9 from …”) and in the About page’s numbers.'],
            ]" :link="route('home')" />
        </div>
    </div>
@endsection
