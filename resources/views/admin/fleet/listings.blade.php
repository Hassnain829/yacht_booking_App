@extends('layouts.admin', ['title' => 'Listing reviews', 'active' => 'listings'])

{{-- Listing reviews (6.4): owner listings by status — waiting for review (oldest submission first), sent back for
     changes, drafts still with their owners, rejected. Published owner boats are in Admin → Boats. --}}
@php
    $tabs = ['pending' => 'Waiting for review', 'edits' => 'Edits to review', 'changes' => 'Changes requested', 'drafts' => 'Drafts', 'rejected' => 'Rejected'];
    $counts['edits'] = $editsCount;
    $tones = ['pending_review' => 'warning', 'changes_requested' => 'danger', 'rejected' => 'danger', 'draft' => 'muted', 'published' => 'success', 'paused' => 'muted'];
    $tz = config('app.display_timezone');
@endphp

@section('content')
    <x-admin.page-header title="Listing reviews" description="Owner boats waiting for approval. Check details, photos, insurance and pricing, then approve, ask for changes or reject." />

    <div class="mt-6 flex flex-wrap items-center gap-3">
        <nav class="no-scrollbar relative flex max-w-full gap-1 overflow-x-auto rounded-full bg-white p-1 text-xs font-bold shadow-xs ring-1 ring-navy-100" aria-label="Listing status">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('admin.listings.index', array_filter(['status' => $key === 'pending' ? null : $key, 'q' => $search ?: null])) }}" @class(['shrink-0 rounded-full px-4 py-2', 'bg-navy-950 text-white' => $tab === $key, 'text-navy-500 hover:text-navy-950' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }} <span class="opacity-60">{{ $counts[$key] ?? 0 }}</span></a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('admin.listings.index') }}" class="relative min-w-[14rem] flex-1" role="search">
            @if ($tab !== 'pending')
                <input type="hidden" name="status" value="{{ $tab }}">
            @endif
            <label for="listings-q" class="sr-only">Search listings</label>
            <i data-lucide="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-navy-400"></i>
            <input id="listings-q" name="q" type="search" maxlength="60" value="{{ $search }}" placeholder="Boat title, owner email or last name" class="w-full rounded-full border border-navy-200 bg-white py-2.5 pl-10 pr-4 text-sm text-navy-900 focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100">
        </form>
    </div>

    <div class="mt-6 space-y-4">
        @forelse ($listings as $boat)
            <article class="flex flex-col gap-5 rounded-2xl bg-white p-4 shadow-xs ring-1 ring-navy-100 sm:flex-row sm:items-center sm:p-5">
                <div class="aspect-[16/10] w-full shrink-0 overflow-hidden rounded-xl bg-navy-50 sm:aspect-auto sm:h-24 sm:w-36">
                    @if ($cover = $boat->photos->first()?->url('card'))
                        <img src="{{ $cover }}" alt="" loading="lazy" class="h-full w-full object-cover">
                    @else
                        <div class="grid h-full place-items-center text-navy-300"><i data-lucide="image-off" class="h-6 w-6"></i></div>
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-bold text-navy-950">{{ $boat->title ?: 'Untitled boat' }}</p>
                    <p class="mt-0.5 truncate text-sm text-navy-500">{{ collect([trim($boat->year.' '.$boat->make.' '.$boat->model), $boat->length_ft ? $boat->length_ft.' ft' : null, $boat->marina_name ?? $boat->city])->filter()->implode(' · ') ?: 'Details not added yet' }}</p>
                    <p class="mt-1 text-xs text-navy-400">
                        {{ trim(($boat->owner?->first_name ?? '').' '.($boat->owner?->last_name ?? '')) ?: 'Owner' }}
                        · {{ $boat->submitted_at && $tab === 'pending' ? 'submitted '.$boat->submitted_at->setTimezone($tz)->format('M j, g:i A') : 'updated '.$boat->updated_at->setTimezone($tz)->format('M j') }}
                        · {{ $boat->photos_count }} {{ Str::plural('photo', $boat->photos_count) }}
                        · {{ match ($boat->insurance?->insurance_type) { 'commercial' => 'Commercial insurance', 'recreational' => 'Recreational insurance', default => 'Insurance not chosen' } }}
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <x-admin.pill :tone="$tones[$boat->status->value] ?? 'muted'">{{ $boat->status === App\Enums\BoatStatus::Draft ? 'Draft' : $boat->status->label() }}</x-admin.pill>
                    <x-button :href="route('admin.listings.show', $boat)" :variant="in_array($tab, ['pending', 'edits'], true) ? 'dark' : 'outline'" size="sm">{{ in_array($tab, ['pending', 'edits'], true) ? 'Review' : 'Open' }}</x-button>
                </div>
            </article>
        @empty
            <p class="rounded-2xl bg-white p-10 text-center text-sm text-navy-500 ring-1 ring-navy-100">{{ $search !== '' ? 'No listings match your search.' : 'Nothing here right now.' }}</p>
        @endforelse
    </div>

    <x-admin.pagination :paginator="$listings" />
@endsection
