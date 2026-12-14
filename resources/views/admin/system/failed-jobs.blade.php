@extends('layouts.admin', ['title' => 'Failed jobs', 'active' => 'failed-jobs'])

{{--
    Admin → System → Failed jobs (PLAN §12, 9.3; Admin\FailedJobController): queued work (mostly emails) that failed
    after 3 tries. Retry puts it back on the queue (the scheduler's worker sends it within a minute); Delete forgets it.
--}}
@section('content')
    <x-admin.page-header title="Failed jobs" description="Emails and other background work that failed after 3 tries. Retry once the cause is fixed (e.g. the mail settings)." />

    <x-admin.card flush class="mt-6">
        @if ($jobs->isEmpty())
            <p class="p-10 text-center text-sm text-navy-500">Nothing has failed. Emails and background jobs are running normally.</p>
        @else
            <ul class="divide-y divide-navy-100">
                @foreach ($jobs as $job)
                    <li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-navy-950">{{ $job->name }} <span class="font-normal text-navy-400">· {{ $job->queue }}</span></p>
                            <p class="mt-0.5 break-words text-xs text-red-700">{{ $job->error }}</p>
                            <p class="mt-1 text-xs text-navy-400">Failed {{ \Carbon\CarbonImmutable::parse($job->failed_at)->setTimezone(config('app.display_timezone'))->format('M j, g:i A') }}</p>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <form method="POST" action="{{ route('admin.failed-jobs.retry', $job->uuid) }}">
                                @csrf
                                <x-button type="submit" variant="dark" size="sm" icon-left="rotate-ccw">Retry</x-button>
                            </form>
                            <form method="POST" action="{{ route('admin.failed-jobs.destroy', $job->uuid) }}">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" variant="outline" size="sm">Delete</x-button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-admin.card>

    <x-admin.pagination :paginator="$jobs" />
@endsection
