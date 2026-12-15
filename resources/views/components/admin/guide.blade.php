{{--
    "How this works" on an admin page (10.B.6): a few numbered steps, folded away (a native <details>, no script).
    <x-admin.guide :steps="['Guests pay…', 'You approve…']" /> — each step is plain text; `title` changes the label.
--}}
@props(['steps' => [], 'title' => 'How this works'])

<details {{ $attributes->class('group rounded-2xl bg-white shadow-xs ring-1 ring-navy-100') }}>
    <summary class="flex cursor-pointer list-none items-center gap-3 px-5 py-3.5 text-sm font-bold text-navy-900 [&::-webkit-details-marker]:hidden">
        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-brass-100 text-brass-700"><i data-lucide="lightbulb" class="h-4 w-4"></i></span>
        <span class="flex-1">{{ $title }}</span>
        <i data-lucide="chevron-down" class="h-4 w-4 text-navy-400 transition group-open:rotate-180"></i>
    </summary>
    <ol class="grid gap-3 border-t border-navy-100 px-5 py-4 text-sm text-navy-600 md:grid-cols-2">
        @foreach ($steps as $step)
            <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-navy-50 text-xs font-bold text-brass-700">{{ $loop->iteration }}</span><span class="leading-relaxed">{{ $step }}</span></li>
        @endforeach
    </ol>
</details>
