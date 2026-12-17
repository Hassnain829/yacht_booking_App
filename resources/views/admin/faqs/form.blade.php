@extends('layouts.admin', ['title' => $faq->exists ? 'Edit a question' : 'Add a question', 'active' => 'faqs'])

{{-- Add or edit a question (10.C.2): the home page's FAQ and / or the Contact page's "Quick answers". --}}
@php
    $editing = $faq->exists;
@endphp

@section('content')
    <x-admin.page-header :title="$editing ? 'Edit a question' : 'Add a question'" :back="['All questions', route('admin.faqs.index')]"
        description="A question guests ask, and your answer, on the home page and / or the Contact page." />

    <form method="POST" action="{{ $editing ? route('admin.faqs.update', $faq) : route('admin.faqs.store') }}" class="mt-6 grid gap-6 lg:grid-cols-3">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="min-w-0 space-y-6 lg:col-span-2">
            <x-admin.card title="Question and answer">
                <div class="space-y-5">
                    <x-form.input name="question" label="Question" :value="$faq->question" required :maxlength="App\Http\Requests\Admin\FaqRequest::QUESTION_MAX" data-counter placeholder="e.g. Can we bring our own food and drinks?" hint="As a guest would ask it." />
                    <x-form.textarea name="answer" label="Answer" :value="$faq->answer" rows="6" required :maxlength="App\Http\Requests\Admin\FaqRequest::ANSWER_MAX" data-counter placeholder="Absolutely — most charters are BYOB (21+)…" hint="Plain text, a few sentences. On the Contact page, a sentence or two reads best." />
                </div>
            </x-admin.card>
        </div>

        <x-admin.form-aside>
            <x-admin.card title="On the site">
                <div class="space-y-5">
                    <fieldset class="space-y-3">
                        <legend class="text-sm font-bold text-navy-800">Show it on</legend>
                        <x-form.checkbox name="on_home" hidden-zero :checked="$faq->on_home">Home page<span class="block text-xs text-navy-500">The FAQ near the bottom of the home page.</span></x-form.checkbox>
                        <x-form.checkbox name="on_contact" hidden-zero :checked="$faq->on_contact">Contact page<span class="block text-xs text-navy-500">“Quick answers” at the bottom of the Contact page.</span></x-form.checkbox>
                    </fieldset>
                    <x-form.checkbox name="is_active" hidden-zero :checked="$faq->is_active">Show this question<span class="block text-xs text-navy-500">Hidden questions are kept here but show nowhere.</span></x-form.checkbox>
                    <x-form.input name="sort" label="Order" type="number" :value="$faq->sort" required min="0" max="9999" hint="Lower numbers come first." />
                </div>
            </x-admin.card>

            <x-admin.on-website note="Hidden, or with neither page ticked, it shows nowhere." :link="route('home')" :places="[
                ['house', 'Home page', 'When “Home page” is ticked: the question opens to show the answer, in the FAQ section.'],
                ['mail', 'Contact page', 'When “Contact page” is ticked: in “Quick answers” at the bottom of the page, opening to show the answer.'],
            ]" />

            <x-admin.form-actions :submit="$editing ? 'Save changes' : 'Add question'" :cancel="route('admin.faqs.index')" />

            @if ($editing)
                <x-admin.card title="Delete">
                    <p class="text-sm leading-relaxed text-navy-600">Deleting removes the question for good. To keep it for later, untick “Show this question” instead.</p>
                    <button type="button" data-open-modal="destroy-record" class="mt-4 inline-flex items-center gap-2 rounded-full border border-red-200 px-5 py-2.5 text-sm font-bold text-red-700 transition hover:bg-red-50"><i data-lucide="trash-2" class="h-4 w-4"></i>Delete question</button>
                </x-admin.card>
            @endif
        </x-admin.form-aside>

        <x-admin.form-bar :submit="$editing ? 'Save changes' : 'Add question'" :cancel="route('admin.faqs.index')" />
    </form>

    @if ($editing)
        @push('modals')
            <x-admin.modal id="destroy-record" title="Delete this question" :open="old('dialog') === 'destroy-record' && $errors->getBag('sensitive')->any()">
                <x-admin.sensitive-form id="destroy-record" :action="route('admin.faqs.destroy', $faq)" method="DELETE" submit="Delete" danger />
            </x-admin.modal>
        @endpush
    @endif
@endsection
