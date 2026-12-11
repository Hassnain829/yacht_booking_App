{{--
    One listing in "My boats" (mockup my-boats.js; real since 6.1). $boat: the card shape from Owner\BoatController.
    A draft continues in the wizard or is deleted (asks first, pages/owner-boats.js); a listing sent back for changes
    opens the wizard again; managing a published boat comes with 6.5.
--}}
<article class="flex flex-col gap-5 rounded-[1.75rem] bg-white p-4 shadow-card ring-1 ring-navy-100 sm:flex-row sm:p-5" data-boat="{{ $boat->ulid }}">
    <div class="relative aspect-[16/10] w-full shrink-0 overflow-hidden rounded-2xl bg-navy-50 sm:aspect-auto sm:h-36 sm:w-56">
        @if ($boat->cover)
            <img src="{{ $boat->cover }}" alt="" loading="lazy" class="h-full w-full object-cover">
        @else
            <div class="grid h-full place-items-center text-navy-300"><i data-lucide="image-off" class="h-8 w-8"></i></div>
        @endif
        <span class="absolute bottom-2 left-2 rounded-md bg-navy-950/75 px-2 py-0.5 text-[10px] font-bold text-white backdrop-blur">{{ $boat->photos_count }} {{ Str::plural('photo', $boat->photos_count) }}</span>
    </div>
    <div class="flex min-w-0 flex-1 flex-col">
        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-full px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider {{ $boat->status_class }}">{{ $boat->status_label }}</span>
            <span class="text-xs text-navy-400">Updated {{ $boat->updated_at->setTimezone(config('app.display_timezone'))->format('M j, Y') }} · ID {{ substr($boat->ulid, -8) }}</span>
        </div>
        <h2 class="mt-2 truncate font-display text-2xl text-navy-950">{{ $boat->display_title }}</h2>
        <p class="mt-1 truncate text-sm text-navy-500">{{ $boat->meta ?: 'Details not added yet' }}</p>
        @if ($boat->status === 'draft')
            <p class="mt-2 inline-flex items-center gap-1.5 text-xs font-semibold text-navy-600"><i data-lucide="list-checks" class="h-4 w-4 text-brass-500"></i>Next up: {{ $boat->next_up }}</p>
        @elseif ($boat->status === 'pending_review')
            <p class="mt-2 inline-flex items-center gap-1.5 text-xs font-semibold text-navy-600"><i data-lucide="clock" class="h-4 w-4 text-brass-500"></i>Our team reviews new listings within 2 business days</p>
        @elseif ($boat->status === 'changes_requested')
            <p class="mt-2 rounded-xl bg-red-50 p-3 text-xs leading-relaxed text-red-800 ring-1 ring-red-200"><strong>Our team asked for changes:</strong> {{ $boat->review_notes ?: 'see the email we sent you.' }}</p>
        @elseif ($boat->status === 'rejected')
            <p class="mt-2 rounded-xl bg-red-50 p-3 text-xs leading-relaxed text-red-800 ring-1 ring-red-200"><strong>We can't list this boat:</strong> {{ $boat->review_notes ?: 'see the email we sent you.' }}</p>
        @elseif ($boat->status === 'paused')
            <p class="mt-2 inline-flex items-center gap-1.5 text-xs font-semibold text-navy-600"><i data-lucide="pause" class="h-4 w-4 text-navy-400"></i>Paused · off the site until you unpause it</p>
        @elseif ($boat->status === 'published')
            <p class="mt-2 inline-flex items-center gap-1.5 text-xs font-semibold text-navy-600">
                @if ($boat->booking_enabled)
                    <i data-lucide="circle-check" class="h-4 w-4 text-emerald-600"></i>Live on the site · taking bookings
                @else
                    <i data-lucide="eye-off" class="h-4 w-4 text-navy-400"></i>Live · not taking bookings right now
                @endif
            </p>
        @endif
        @if ($boat->changes_pending)
            <p class="mt-2 inline-flex items-center gap-1.5 text-xs font-semibold text-amber-800"><i data-lucide="clock" class="h-4 w-4"></i>{{ $boat->changes_submitted ? 'Your changes are with our team' : 'You have changes to submit' }}</p>
        @endif
        <div class="mt-4 flex flex-wrap items-center justify-end gap-2 sm:mt-auto sm:pt-4">
            @if ($boat->delete_url)
                <form method="POST" action="{{ $boat->delete_url }}" data-delete-draft="{{ $boat->display_title }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-full px-4 py-2.5 text-xs font-bold text-navy-400 hover:bg-red-50 hover:text-red-600">Delete</button>
                </form>
            @endif
            @if ($boat->manage_url)
                <a href="{{ $boat->edit_url }}" class="rounded-full px-4 py-2.5 text-xs font-bold text-navy-600 hover:bg-navy-50 hover:text-navy-950">Edit listing</a>
                <x-button :href="$boat->manage_url" class="uppercase tracking-wider">Manage</x-button>
            @elseif ($boat->edit_url)
                <x-button :href="$boat->edit_url" class="uppercase tracking-wider">{{ $boat->status === 'draft' ? 'Continue listing' : 'Edit listing' }}</x-button>
            @endif
        </div>
    </div>
</article>
