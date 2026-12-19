{{-- One admin sidebar link (layouts/admin.blade.php): [key, icon, label, url, badge]. --}}
@php
    [$key, $icon, $label, $url, $badge] = $item;
    $isCurrent = ($active ?? '') === $key;
@endphp
<li>
    <a href="{{ $url }}" @class([
        'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition',
        'bg-white/10 text-white' => $isCurrent,
        'text-white/65 hover:bg-white/5 hover:text-white' => ! $isCurrent,
    ]) @if ($isCurrent) aria-current="page" @endif>
        <i data-lucide="{{ $icon }}" @class(['h-4 w-4 shrink-0', 'text-brass-300' => $isCurrent])></i>
        <span class="flex-1">{{ $label }}</span>
        @if ($badge)
            <span class="rounded-full bg-brass-400 px-2 py-0.5 text-[10px] font-extrabold text-navy-950">{{ $badge }}</span>
        @endif
    </a>
</li>
