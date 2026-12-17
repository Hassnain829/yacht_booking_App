@extends('layouts.admin', ['title' => 'FAQs', 'active' => 'faqs'])

{{--
    Admin → Website → FAQs (10.C.2; Admin\FaqController): the questions on the home page's FAQ and the Contact page's
    "Quick answers", in order (shown ones first), filtered by where they show.
--}}
@php
    $where = fn ($faq) => array_values(array_filter([$faq->on_home ? 'Home page' : null, $faq->on_contact ? 'Contact page' : null]));
@endphp

@section('content')
    <x-admin.page-header title="FAQs" description="Questions and answers on the home page and the Contact page.">
        <x-slot:actions>
            <x-button :href="route('admin.faqs.create', $place !== 'all' ? ['place' => $place] : [])" variant="dark" icon-left="plus">Add a question</x-button>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.guide class="mt-6" :steps="[
        'The home page shows the questions ticked for “Home page”, as an accordion next to “Talk to a charter expert”. Six to eight works best.',
        'The Contact page shows the ones ticked for “Contact page” in “Quick answers” at the bottom of the page. Keep those to a sentence or two.',
        'Lower order numbers come first. Hide a question to keep it for later; with none shown, that section is left out.',
        'Answers are plain text. Keep them true to how bookings work today — the checkout, cancellation and weather rules.',
    ]" />

    <nav class="no-scrollbar mt-6 flex gap-1 overflow-x-auto rounded-full bg-white p-1 text-xs font-bold shadow-xs ring-1 ring-navy-100 sm:inline-flex" aria-label="Show">
        @foreach ($places as $key => $label)
            <a href="{{ route('admin.faqs.index', $key === 'all' ? [] : ['place' => $key]) }}" @class(['inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-4 py-2', 'bg-navy-950 text-white' => $place === $key, 'text-navy-500 hover:text-navy-950' => $place !== $key]) @if ($place === $key) aria-current="page" @endif>
                {{ $label }} <span @class(['text-white/60' => $place === $key, 'text-navy-300' => $place !== $key])>{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <x-admin.card flush class="mt-4">
        <x-admin.table min="min-w-[40rem]">
            <x-slot:head>
                <th scope="col">Question</th>
                <th scope="col">Shows on</th>
                <th scope="col">Shown</th>
                <th scope="col" class="text-right">Order</th>
            </x-slot:head>
            @forelse ($faqs as $faq)
                <tr data-href="{{ route('admin.faqs.edit', $faq) }}">
                    <td>
                        <a href="{{ route('admin.faqs.edit', $faq) }}" class="font-bold text-navy-950 hover:underline">{{ $faq->question }}</a>
                        <span class="mt-0.5 line-clamp-1 max-w-[34rem] text-xs text-navy-500">{{ $faq->answer }}</span>
                    </td>
                    <td class="whitespace-nowrap">
                        @forelse ($where($faq) as $label)
                            <x-admin.pill tone="navy">{{ $label }}</x-admin.pill>
                        @empty
                            <span class="text-xs font-semibold text-amber-700">Nowhere — tick a page</span>
                        @endforelse
                    </td>
                    <td><x-admin.pill :tone="$faq->is_active ? 'success' : 'muted'">{{ $faq->is_active ? 'Shown' : 'Hidden' }}</x-admin.pill></td>
                    <td class="text-right text-navy-500">{{ $faq->sort }}</td>
                </tr>
            @empty
                <x-admin.empty-row colspan="4" icon="message-circle-question-mark" :title="$place === 'all' ? 'No questions yet' : 'No questions on the '.Str::lower($places[$place]).' yet'"
                    text="Answer what guests ask most often — the captain, food and drinks, the weather, where to board." action="Add a question" :url="route('admin.faqs.create', $place !== 'all' ? ['place' => $place] : [])" />
            @endforelse
        </x-admin.table>
    </x-admin.card>
@endsection
