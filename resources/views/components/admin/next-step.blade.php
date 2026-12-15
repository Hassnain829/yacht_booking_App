{{--
    The one thing to do next on a record's page (10.B.6), at the top of the page.
    <x-admin.next-step tone="warning" icon="hand-coins" title="The guest asked for a refund" action="Decide" href="#refunds">…</x-admin.next-step>
    tone: danger | warning | info | success | muted. An action is a link (`href`, e.g. "#captain") or opens a dialog
    (`modal` = its id).
--}}
@props(['tone' => 'info', 'icon' => 'info', 'title', 'action' => null, 'href' => null, 'modal' => null, 'eyebrow' => null])

@php
    $styles = match ($tone) {
        'danger' => ['bg-red-50 ring-red-200', 'bg-red-600 text-white', 'text-red-700'],
        'warning' => ['bg-amber-50 ring-amber-200', 'bg-amber-500 text-white', 'text-amber-800'],
        'success' => ['bg-emerald-50 ring-emerald-200', 'bg-emerald-600 text-white', 'text-emerald-800'],
        'muted' => ['bg-white ring-navy-100', 'bg-navy-100 text-navy-500', 'text-navy-400'],
        default => ['bg-navy-950 ring-navy-950', 'bg-brass-400 text-navy-950', 'text-brass-300'],
    };
    $dark = ! in_array($tone, ['danger', 'warning', 'success', 'muted'], true);
@endphp

<section {{ $attributes->class(['flex flex-col gap-4 rounded-2xl p-4 ring-1 sm:flex-row sm:items-center sm:p-5', $styles[0]]) }} aria-label="{{ $eyebrow ?? 'Next step' }}">
    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full {{ $styles[1] }}"><i data-lucide="{{ $icon }}" class="h-5 w-5"></i></span>
    <div class="min-w-0 flex-1">
        <p class="text-[11px] font-bold uppercase tracking-[0.18em] {{ $styles[2] }}">{{ $eyebrow ?? (in_array($tone, ['success', 'muted'], true) ? 'Where it stands' : 'Next step') }}</p>
        <p @class(['mt-0.5 text-base font-extrabold', 'text-white' => $dark, 'text-navy-950' => ! $dark])>{{ $title }}</p>
        @if (trim($slot) !== '')
            <p @class(['mt-1 text-sm leading-relaxed', 'text-white/70' => $dark, 'text-navy-600' => ! $dark])>{{ $slot }}</p>
        @endif
    </div>
    @if ($action && ($href || $modal))
        @if ($modal)
            <x-button type="button" size="sm" :variant="$dark ? 'primary' : 'dark'" icon="arrow-right" data-open-modal="{{ $modal }}" class="self-start sm:self-center">{{ $action }}</x-button>
        @else
            <x-button :href="$href" size="sm" :variant="$dark ? 'primary' : 'dark'" icon="arrow-right" class="self-start sm:self-center">{{ $action }}</x-button>
        @endif
    @endif
</section>
