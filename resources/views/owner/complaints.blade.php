@extends('layouts.app', [
    'title' => 'Complaints',
    'page' => 'owner-complaints',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

{{--
    Guests' reports about the owner's trips (PLAN §7.6, 7.4; Owner\ComplaintController). Open ones first. The guest
    is "First L." — never their phone or email (D24). Photos are private files (FileController + MediaPolicy: the
    boat's owner may open them). The response is sent once through lib/http.js (pages/owner-complaints.js).
--}}
@php
    $tz = config('app.display_timezone');
    $statusFor = fn (App\Models\BookingComplaint $complaint) => match (true) {
        $complaint->isOpen() && $complaint->owner_response === null => ['Waiting for your response', 'bg-amber-100 text-amber-800'],
        $complaint->isOpen() => ['Under review', 'bg-navy-100 text-navy-700'],
        $complaint->status === App\Enums\ComplaintStatus::Resolved => ['Resolved', 'bg-emerald-100 text-emerald-800'],
        default => ['Closed — no action', 'bg-navy-100 text-navy-700'],
    };
@endphp

@section('content')
    <x-owner.shell active="complaints" heading="Complaints" intro="Guests can report a problem up to {{ $windowHours }} hours after a trip. While a report is open, that trip's earnings are on hold. Reply with your side of the story — our team reviews both before deciding.">
        <div class="mt-10 space-y-5">
            @forelse ($complaints as $complaint)
                @php
                    [$statusLabel, $statusClass] = $statusFor($complaint);
                    $booking = $complaint->booking;
                    $guest = trim(($booking->contact_first_name ?: 'Guest').' '.($booking->contact_last_name ? mb_substr($booking->contact_last_name, 0, 1).'.' : ''));
                    $onHold = $held[$complaint->getKey()] ?? 0;
                    $photoCount = $complaint->photos->count();
                @endphp
                <article id="complaint-{{ $complaint->ulid }}" class="scroll-mt-28 rounded-[1.75rem] bg-white p-5 shadow-card ring-1 ring-navy-100 md:p-7">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider {{ $statusClass }}" data-complaint-status>{{ $statusLabel }}</span>
                        <span class="text-xs text-navy-400">Reported {{ $complaint->opened_at->setTimezone($tz)->format('M j, Y · g:i A') }}</span>
                    </div>
                    <h2 class="mt-3 font-display text-2xl text-navy-950">{{ $complaint->category->label() }}</h2>
                    <p class="mt-1 text-sm text-navy-500">{{ $booking->experience?->name ?? 'Private charter' }} · {{ $booking->boat?->title }} · {{ $booking->starts_at->setTimezone($tz)->format('D, M j') }} · {{ $booking->reference }}</p>

                    <figure class="mt-5 rounded-2xl bg-navy-50/70 p-5">
                        <blockquote class="whitespace-pre-line text-sm leading-relaxed text-navy-800">“{{ $complaint->description }}”</blockquote>
                        <figcaption class="mt-3 flex flex-wrap items-center gap-3 text-xs font-semibold text-navy-500">
                            <span>— {{ $guest }}</span>
                            @if ($photoCount)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 ring-1 ring-navy-100"><i data-lucide="image" class="h-3.5 w-3.5 text-brass-500"></i>{{ $photoCount }} {{ Str::plural('photo', $photoCount) }} attached</span>
                            @endif
                        </figcaption>
                        @if ($photoCount)
                            <div class="mt-4 flex flex-wrap gap-2">
                                @foreach ($complaint->photos as $photo)
                                    <a href="{{ route('files.show', $photo->uuid) }}" target="_blank" rel="noopener" class="block h-20 w-24 overflow-hidden rounded-lg ring-1 ring-navy-100 hover:ring-navy-300">
                                        <img src="{{ route('files.show', $photo->uuid) }}" alt="Photo {{ $loop->iteration }} from the guest" class="h-full w-full object-cover" loading="lazy">
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </figure>

                    @if ($complaint->isOpen() && $onHold > 0)
                        <p class="mt-4 flex items-start gap-2 text-xs font-semibold text-amber-800"><i data-lucide="shield-alert" class="h-4 w-4 shrink-0"></i>{{ money($onHold, 'always') }} of earnings for this trip is on hold until our team resolves the report.</p>
                    @endif

                    <div class="mt-5" data-response>
                        @if ($complaint->owner_response !== null)
                            <div class="rounded-2xl border border-navy-100 p-5">
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-navy-400">Your response</p>
                                <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-navy-700">{{ $complaint->owner_response }}</p>
                                <p class="mt-3 text-xs font-semibold text-navy-400">Sent {{ $complaint->owner_responded_at?->setTimezone($tz)->format('M j, Y · g:i A') }}</p>
                            </div>
                        @elseif ($complaint->isOpen())
                            <form class="space-y-3" data-response-form data-action="{{ route('owner.complaints.respond', $complaint) }}" novalidate>
                                <label for="response-{{ $complaint->ulid }}" class="text-sm font-bold text-navy-800">Your response</label>
                                <textarea id="response-{{ $complaint->ulid }}" name="response" rows="4" maxlength="2000" required placeholder="What happened on the trip? Our team reads every response before deciding." class="w-full rounded-xl border border-navy-200 bg-white px-4 py-3 text-sm text-navy-950 placeholder:text-navy-300 focus:border-navy-950 focus:outline-hidden focus:ring-4 focus:ring-navy-100"></textarea>
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <span class="text-xs text-navy-400"><span data-count>2000</span> characters left</span>
                                    <x-button type="submit" variant="dark">Send response</x-button>
                                </div>
                            </form>
                        @endif
                    </div>

                    @unless ($complaint->isOpen())
                        <div @class(['mt-5 flex gap-3 rounded-2xl p-5 text-sm ring-1', 'bg-red-50 text-red-900 ring-red-200' => $complaint->deduction_cents > 0, 'bg-emerald-50 text-emerald-900 ring-emerald-200' => $complaint->deduction_cents === 0])>
                            <i data-lucide="{{ $complaint->deduction_cents > 0 ? 'circle-minus' : 'circle-check' }}" class="h-5 w-5 shrink-0"></i>
                            <div>
                                <p class="font-bold">{{ $complaint->deduction_cents > 0 ? money($complaint->deduction_cents, 'always').' deducted from your earnings' : 'No deduction' }} · {{ $complaint->resolved_at?->setTimezone($tz)->format('M j, Y') }}</p>
                                <p class="mt-1 whitespace-pre-line leading-relaxed opacity-90">{{ $complaint->resolution_note }}</p>
                            </div>
                        </div>
                    @endunless
                </article>
            @empty
                <div class="rounded-[2rem] border-2 border-dashed border-navy-200 bg-white px-6 py-14 text-center">
                    <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-navy-50 text-navy-400"><i data-lucide="smile" class="h-7 w-7"></i></span>
                    <h2 class="mt-4 font-display text-2xl text-navy-950">No complaints</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm text-navy-500">Nice work — no guest has reported a problem.</p>
                </div>
            @endforelse
        </div>
    </x-owner.shell>
@endsection
