{{--
    An empty list or section (10.B.3 / 10.B.6): what is going on and the next step.
    <x-admin.empty-state icon="inbox" title="No messages yet" text="…" action="Add the first …" :url="route(…)" />
    `clear` = the list's address without its search / filters (a "Clear filters" button). Inside a table use
    x-admin.empty-row (the same look in a row).
--}}
@props(['icon' => 'inbox', 'title', 'text' => null, 'action' => null, 'url' => null, 'clear' => null, 'actionIcon' => 'plus'])

<div {{ $attributes->class('mx-auto flex max-w-md flex-col items-center px-6 py-10 text-center') }}>
    <span class="grid h-14 w-14 place-items-center rounded-full bg-brass-100 text-brass-700"><i data-lucide="{{ $icon }}" class="h-6 w-6"></i></span>
    <p class="mt-4 text-base font-extrabold text-navy-950">{{ $title }}</p>
    @if ($text)
        <p class="mt-1 text-sm leading-relaxed text-navy-500">{{ $text }}</p>
    @endif
    @if (($action && $url) || $clear)
        <div class="mt-5 flex flex-wrap justify-center gap-2">
            @if ($action && $url)
                <x-button :href="$url" size="sm" :icon-left="$actionIcon">{{ $action }}</x-button>
            @endif
            @if ($clear)
                <x-button :href="$clear" size="sm" variant="outline" icon-left="x">Clear filters</x-button>
            @endif
        </div>
    @endif
</div>
