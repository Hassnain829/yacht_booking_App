{{--
    An empty list (10.B.3): what is going on and the next step, inside an x-admin.table.
    <x-admin.empty-row colspan="6" icon="gift" title="No add-ons yet" text="…" action="Add the first add-on" :url="route(…)" />
    `clear` = the list's address without its search / filters (a "Clear filters" button).
--}}
@props(['colspan', 'icon' => 'inbox', 'title', 'text' => null, 'action' => null, 'url' => null, 'clear' => null])

<tr>
    <td colspan="{{ $colspan }}">
        <div class="mx-auto flex max-w-md flex-col items-center py-10 text-center">
            <span class="grid h-14 w-14 place-items-center rounded-full bg-brass-100 text-brass-700"><i data-lucide="{{ $icon }}" class="h-6 w-6"></i></span>
            <p class="mt-4 text-base font-extrabold text-navy-950">{{ $title }}</p>
            @if ($text)
                <p class="mt-1 text-sm leading-relaxed text-navy-500">{{ $text }}</p>
            @endif
            @if (($action && $url) || $clear)
                <div class="mt-5 flex flex-wrap justify-center gap-2">
                    @if ($action && $url)
                        <x-button :href="$url" size="sm" icon-left="plus">{{ $action }}</x-button>
                    @endif
                    @if ($clear)
                        <x-button :href="$clear" size="sm" variant="outline" icon-left="x">Clear filters</x-button>
                    @endif
                </div>
            @endif
        </div>
    </td>
</tr>
