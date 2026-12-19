@extends('layouts.admin', ['title' => 'Legal pages', 'active' => 'website-legal'])

{{--
    Admin → Website → Legal pages (10.C.5; Admin\LegalPageController, LegalPageService): one page at a time (Terms,
    Privacy, Cancellation policy) — its heading, the line under it and its text in simple Markdown. Preview opens the
    page in a new tab without saving; Save changes adds a version (History keeps the earlier ones). `base` is the
    version this form was opened on, so a save never replaces someone else's newer text unseen.
--}}
@php
    $R = App\Http\Requests\Admin\LegalPageRequest::class;
    $label = $pages[$legalPage]['label'];
    $tz = config('app.display_timezone');
    $updated = \Carbon\CarbonImmutable::parse($current['updated_on'])->format('F j, Y');
    $formatting = [
        ['## Section heading', 'A section — listed under “On this page”'],
        ['### Smaller heading', 'A heading inside a section'],
        ['**bold words**', 'Bold words'],
        ['- an item', 'A bulleted list, one item a line'],
        ['1. a step', 'A numbered list'],
        ['[the words](https://…)', 'A link (other websites open in a new tab)'],
        ['An empty line', 'Starts a new paragraph'],
        ['## Heading {#weather}', 'Keeps a fixed link to that section (#weather) even if its words change'],
    ];
    $places = [
        'terms' => [
            ['scale', 'Terms of Service page', 'The whole page — linked from the footer of every page.'],
            ['user-plus', 'Sign-up forms', '“I agree to the Terms of Service and the Privacy Policy” — creating an account, signing in at checkout, a captain’s invite.'],
            ['sailboat', 'Listing a boat', 'The “listing standards” link while an owner lists a boat.'],
        ],
        'privacy' => [
            ['scale', 'Privacy Policy page', 'The whole page — linked from the footer of every page.'],
            ['user-plus', 'Sign-up forms', '“I agree to the Terms of Service and the Privacy Policy” — creating an account, signing in at checkout, a captain’s invite.'],
        ],
        'cancellation' => [
            ['scale', 'Cancellation Policy page', 'The whole page — the footer links “Cancellation Policy” and “Weather Policy” (the #weather section).'],
            ['sailboat', 'Boat pages and the fleet', '“Full policy” under each boat’s cancellation policy, and the fleet page’s policy link.'],
            ['credit-card', 'Checkout', '“I agree to the … cancellation & weather policy” before paying.'],
            ['calendar-check', 'A guest’s trip page', '“Full cancellation policy” next to the refund rules.'],
        ],
    ][$legalPage];
@endphp

@section('content')
    <x-admin.page-header title="Legal pages" description="Your Terms of Service, Privacy Policy and Cancellation Policy — what guests, owners and captains agree to." />

    <nav class="no-scrollbar mt-6 flex gap-1 overflow-x-auto rounded-full bg-white p-1 text-xs font-bold shadow-xs ring-1 ring-navy-100 sm:inline-flex" aria-label="Legal pages">
        @foreach ($pages as $key => $info)
            <a href="{{ route('admin.website.legal.edit', $key) }}" @class(['inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-4 py-2', 'bg-navy-950 text-white' => $legalPage === $key, 'text-navy-500 hover:text-navy-950' => $legalPage !== $key]) @if ($legalPage === $key) aria-current="page" @endif>{{ $info['label'] }}</a>
        @endforeach
    </nav>

    <x-admin.guide class="mt-6" :steps="[
        'Write the page as plain text. Start each section with ## and a space — every section is listed under “On this page” on the website.',
        'Placeholders such as {email} or {phone} always show your current details from Settings → Business details; {policies} shows the cancellation policies from Catalog → Cancellation policies.',
        'Preview opens the page as guests will see it, in a new tab. Nothing changes on the website until you press Save changes.',
        'For a real change, keep “Change Last updated to today” ticked. For a small fix such as a typo, untick it so the date stays.',
        'Every save is kept under History, so you can always see what the page said before — and copy older text back. Have a lawyer check these pages before you launch.',
    ]" />

    @if ($from)
        <div class="mt-6 flex items-start gap-3 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">
            <i data-lucide="history" class="mt-0.5 h-5 w-5 shrink-0"></i>
            <p><strong>The text saved {{ $from->created_at->timezone($tz)->format('M j, Y · g:i A') }} is in the form below.</strong> It isn’t on the website until you press Save changes. <a href="{{ route('admin.website.legal.edit', $legalPage) }}" class="font-bold underline">Go back to the current text</a></p>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.website.legal.update', $legalPage) }}" class="mt-6 grid gap-6 lg:grid-cols-3">
        @csrf
        @method('PUT')
        <input type="hidden" name="base" value="{{ $current['version'] }}">

        <div class="min-w-0 space-y-6 lg:col-span-2">
            <x-admin.card :title="$label.' · the top of the page'">
                <div class="space-y-5">
                    <x-form.input name="heading" label="Big heading" :value="$form['heading']" required :maxlength="$R::HEADING_MAX" data-counter hint="Put the words shown in gold italics between stars, e.g. Terms of *Service*." />
                    <x-form.textarea name="intro" label="Text under it" :value="$form['intro']" rows="2" required :maxlength="$R::INTRO_MAX" data-counter />
                </div>
            </x-admin.card>

            <x-admin.card :title="$label.' · the text'">
                <x-form.textarea name="body" label="The page’s text" :value="$form['body']" rows="26" required :maxlength="$R::BODY_MAX" data-counter spellcheck="true" class="[&_textarea]:font-mono [&_textarea]:text-[13px] [&_textarea]:leading-6"
                    hint="## starts a section, **bold**, - a list. The formatting guide is beside the text (below it on a phone)." />

                <div class="mt-5 flex flex-col gap-4 border-t border-navy-100 pt-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <x-form.checkbox name="new_date" :checked="true" hidden-zero>Change “Last updated” to today</x-form.checkbox>
                        <p class="ml-8 mt-1 text-xs text-navy-500">The page says “Last updated {{ $updated }}” now. Untick it for a small fix, so the date stays.</p>
                    </div>
                    <x-button type="submit" variant="outline" icon-left="eye" class="shrink-0" formaction="{{ route('admin.website.legal.preview', $legalPage) }}" formtarget="_blank" data-turbo="false" data-preview>Preview on the website</x-button>
                </div>
            </x-admin.card>

            <x-admin.card title="History" flush>
                <x-admin.table min="min-w-[34rem]">
                    <x-slot:head>
                        <th scope="col">Saved</th>
                        <th scope="col">By</th>
                        <th scope="col">“Last updated” shown</th>
                        <th scope="col"><span class="sr-only">Open</span></th>
                    </x-slot:head>
                    @forelse ($versions as $version)
                        <tr data-href="{{ route('admin.website.legal.version', [$legalPage, $version]) }}">
                            <td class="whitespace-nowrap">
                                <a href="{{ route('admin.website.legal.version', [$legalPage, $version]) }}" class="font-bold text-navy-950 hover:underline">{{ $version->created_at->timezone($tz)->format('M j, Y · g:i A') }}</a>
                                @if ($version->ulid === $current['version'])
                                    <x-admin.pill tone="success" class="ml-2">On the website</x-admin.pill>
                                @endif
                            </td>
                            <td class="text-navy-600">{{ $version->user?->name ?? 'The first draft' }}</td>
                            <td class="whitespace-nowrap text-navy-600">{{ $version->updated_on->format('M j, Y') }}</td>
                            <td class="text-right"><span class="text-xs font-bold text-brass-600">View</span></td>
                        </tr>
                    @empty
                        <x-admin.empty-row colspan="4" icon="history" title="Not saved here yet"
                            :text="'The website shows the first draft (last updated '.$updated.'). Your first save keeps that draft here too, so you can always go back to it.'" />
                    @endforelse
                </x-admin.table>
            </x-admin.card>
        </div>

        <x-admin.form-aside>
            <x-admin.card title="Formatting">
                <dl class="space-y-2.5 text-xs">
                    @foreach ($formatting as [$code, $result])
                        <div>
                            <dt><code class="rounded bg-navy-50 px-1.5 py-0.5 font-mono text-[12px] font-semibold text-navy-900">{{ $code }}</code></dt>
                            <dd class="mt-0.5 text-navy-500">{{ $result }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mt-4 text-xs text-navy-500">HTML isn’t used: anything that looks like a tag is refused, so nothing can change how the website works.</p>
            </x-admin.card>

            <x-admin.card title="Placeholders">
                <dl class="space-y-2.5 text-xs">
                    @foreach ($tokens as $token => $meaning)
                        <div>
                            <dt><code class="rounded bg-brass-100 px-1.5 py-0.5 font-mono text-[12px] font-semibold text-brass-800">{{ '{'.$token.'}' }}</code></dt>
                            <dd class="mt-0.5 text-navy-500">{{ $meaning }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-admin.card>

            <x-admin.on-website :link="route($pages[$legalPage]['route'])" :places="$places" />

            <x-admin.form-actions submit="Save changes" :cancel="route('admin.dashboard')" />
        </x-admin.form-aside>

        <x-admin.form-bar submit="Save changes" :cancel="route('admin.dashboard')" />
    </form>
@endsection
