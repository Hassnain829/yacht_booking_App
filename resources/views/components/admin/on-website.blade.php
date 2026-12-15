{{--
    "Where it shows on the website" (10.B.5): on an admin form, every place a record appears on the public site and
    which of its fields show there — so the admin knows what an edit changes. `places` = [[icon, where, what shows], …];
    `link` = the record on the website (opens a new tab), `note` = when it doesn't show at all.
    <x-admin.on-website :places="[['sparkles', 'Experiences page', 'Name, tagline, description, photo']]" :link="$url" note="…" />
--}}
@props(['places' => [], 'link' => null, 'note' => null])

<x-admin.card title="Where it shows on the website" {{ $attributes }}>
    <ul class="space-y-3.5">
        @foreach ($places as [$icon, $where, $what])
            <li class="flex gap-3">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-brass-100 text-brass-700"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></span>
                <span class="min-w-0">
                    <span class="block text-sm font-bold text-navy-950">{{ $where }}</span>
                    <span class="block text-xs leading-relaxed text-navy-500">{{ $what }}</span>
                </span>
            </li>
        @endforeach
    </ul>
    @if ($note)
        <p class="mt-4 flex items-start gap-2 rounded-lg bg-shell px-3 py-2.5 text-xs leading-relaxed text-navy-600"><i data-lucide="info" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-brass-500"></i><span>{{ $note }}</span></p>
    @endif
    @if ($link)
        <a href="{{ $link }}" target="_blank" rel="noopener" class="mt-4 inline-flex items-center gap-1.5 text-sm font-bold text-brass-600 hover:text-brass-700">View on the website <i data-lucide="external-link" class="h-3.5 w-3.5"></i></a>
    @endif
</x-admin.card>
