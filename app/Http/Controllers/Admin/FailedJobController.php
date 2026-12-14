<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin → System → Failed jobs (PLAN §12, 9.3): queued work (emails, mostly) that failed after its 3 tries — what it
 * was, when, and the first line of the error (never the payload). Retry puts it back on the queue; Delete forgets it.
 * Both audit-logged.
 */
class FailedJobController extends Controller
{
    public function index(): View
    {
        Gate::authorize('view-audit-log');
        $jobs = DB::table('failed_jobs')->orderByDesc('failed_at')->orderByDesc('id')->paginate(20, ['uuid', 'queue', 'payload', 'exception', 'failed_at']);
        $jobs->getCollection()->transform(fn ($job) => (object) [
            'uuid' => $job->uuid,
            'queue' => $job->queue,
            'name' => class_basename((string) (json_decode((string) $job->payload, true)['displayName'] ?? 'Job')),
            'error' => mb_strimwidth(trim((string) strtok((string) $job->exception, "\n")), 0, 240, '…'),
            'failed_at' => $job->failed_at,
        ]);

        return view('admin.system.failed-jobs', ['jobs' => $jobs]);
    }

    public function retry(Request $request, string $uuid, AuditService $audit): RedirectResponse
    {
        Gate::authorize('view-audit-log');
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $audit->record('queue.job_retried', null, [], ['job' => $uuid], actor: $request->user());

        return redirect()->route('admin.failed-jobs.index')->with('status', 'The job is back on the queue.');
    }

    public function destroy(Request $request, string $uuid, AuditService $audit): RedirectResponse
    {
        Gate::authorize('view-audit-log');
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->delete() === 1, 404);
        $audit->record('queue.job_deleted', null, [], ['job' => $uuid], actor: $request->user());

        return redirect()->route('admin.failed-jobs.index')->with('status', 'The failed job was deleted.');
    }
}
