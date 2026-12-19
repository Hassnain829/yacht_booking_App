<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Admin\ListQuery;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Audit log (PLAN §8.5, 3.4.7; 10.E: every area, dates and a CSV download): every admin action, status
 * change and money action — who, when, what changed (before → after) and why. Read-only: entries can't be edited
 * or deleted (AuditLog refuses). Filters come from the query string against whitelists (ListQuery).
 */
class AuditLogController extends Controller
{
    /** Filter value => label. "settings" entries have no subject; the rest are morph names. */
    public const AREAS = [
        'booking' => 'Bookings', 'booking_complaint' => 'Complaints', 'payout' => 'Withdrawals', 'platform_payout' => 'Our payouts',
        'boat' => 'Boats', 'harbor' => 'Harbors', 'amenity' => 'Amenities', 'captain' => 'Captains',
        'experience' => 'Experiences', 'addon' => 'Add-ons', 'promo_code' => 'Promo codes', 'cancellation_policy' => 'Cancellation policies',
        'contact_message' => 'Inbox', 'review' => 'Reviews', 'faq' => 'FAQs', 'gallery_photo' => 'Gallery', 'site_content' => 'Website pages', 'legal_page_version' => 'Legal pages',
        'user' => 'Users', 'settings' => 'Settings',
    ];

    /** The most rows one download carries (newest first). */
    public const EXPORT_MAX = 20000;

    public function index(Request $request): View
    {
        Gate::authorize('view-audit-log');
        [$query, $filters] = $this->filtered($request);
        $entries = $query->with('actor')->latest('id')->paginate(30)->withQueryString();

        return view('admin.system.audit', [
            'entries' => $entries,
            'subjects' => $this->subjectNames($entries->getCollection()),
            'filters' => $filters,
            'areas' => self::AREAS,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('view-audit-log');
        [$query] = $this->filtered($request);
        $tz = config('app.display_timezone');

        $rows = function () use ($query, $tz) {
            $written = 0;
            foreach ($query->with('actor')->lazyByIdDesc(500)->chunk(500) as $lazyChunk) {
                $chunk = collect($lazyChunk->all());
                $names = $this->subjectNames($chunk);
                foreach ($chunk as $entry) {
                    /** @var AuditLog $entry */
                    if (++$written > self::EXPORT_MAX) {
                        return;
                    }
                    yield [
                        $entry->created_at->setTimezone($tz)->format('Y-m-d H:i:s'),
                        $entry->actor?->name ?? 'System',
                        $entry->actor?->email ?? '',
                        (string) $entry->ip_address,
                        $entry->action,
                        $entry->subject_type ? (self::AREAS[$entry->subject_type] ?? $entry->subject_type) : (str_starts_with($entry->action, 'settings.') ? 'Settings' : ''),
                        $entry->subject_type ? ($names[$entry->subject_type.':'.$entry->subject_id] ?? ($entry->before['name'] ?? $entry->before['title'] ?? 'deleted')) : '',
                        (string) $entry->reason,
                        self::changes($entry),
                    ];
                }
            }
        };

        return Csv::download('audit-log-'.now($tz)->format('Y-m-d').'.csv', ['When (Chicago)', 'Who', 'Email', 'IP address', 'Action', 'Area', 'Record', 'Why', 'Changes'], $rows());
    }

    /** "field: before → after; …" for the download (each value cut to 200 characters). */
    public static function changes(AuditLog $entry): string
    {
        $show = fn ($value) => Str::limit(is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : (is_bool($value) ? ($value ? 'yes' : 'no') : (string) ($value ?? '—')), 200);
        $keys = array_unique(array_merge(array_keys($entry->before ?? []), array_keys($entry->after ?? [])));

        return implode('; ', array_map(fn (string $key) => $key.': '.$show($entry->before[$key] ?? null).' → '.$show($entry->after[$key] ?? null), $keys));
    }

    /**
     * The entries the filters ask for, and the filters as read (whitelisted) — the page and the download share them.
     *
     * @return array{0: Builder<AuditLog>, 1: array{q: string, area: ?string, who: ?string, from: ?string, to: ?string}}
     */
    private function filtered(Request $request): array
    {
        $list = new ListQuery($request);
        $q = $list->search();
        $area = $list->pick('area', array_keys(self::AREAS));
        $who = $list->pick('who', ['admin', 'system']);
        $from = $list->day('from');
        $to = $list->day('to');
        if ($from !== null && $to !== null && $from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        $query = AuditLog::query()
            ->when($area === 'settings', fn ($query) => $query->where('action', 'like', 'settings.%'))
            ->when($area !== null && $area !== 'settings', fn ($query) => $query->where('subject_type', $area))
            ->when($who === 'system', fn ($query) => $query->whereNull('user_id'))
            ->when($who === 'admin', fn ($query) => $query->whereNotNull('user_id'))
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from->utc()))
            ->when($to !== null, fn ($query) => $query->where('created_at', '<=', $to->endOfDay()->utc()))
            ->when($q !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('action', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('reason', 'like', '%'.addcslashes($q, '%_\\').'%')));

        return [$query, ['q' => $q, 'area' => $area, 'who' => $who, 'from' => $from?->toDateString(), 'to' => $to?->toDateString()]];
    }

    /**
     * "boat:12" => "The Azure" for the given entries — also for records in the Trash or deleted since
     * (then the name the entry itself kept, if any).
     *
     * @param  Collection<int, AuditLog>  $entries
     * @return array<string, string>
     */
    private function subjectNames(Collection $entries): array
    {
        $names = [];
        foreach ($entries->whereNotNull('subject_type')->groupBy('subject_type') as $type => $group) {
            $class = Relation::getMorphedModel($type);
            if ($class === null) {
                continue;
            }
            $query = $class::query();
            if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
                $query->withTrashed();
            }
            foreach ($query->whereKey($group->pluck('subject_id')->unique()->all())->get() as $model) {
                /** @var Model $model */
                $names[$type.':'.$model->getKey()] = Str::limit((string) collect(['reference', 'title', 'name', 'code', 'question', 'email', 'page', 'key'])
                    ->map(fn (string $attribute) => $model->getAttribute($attribute))->first(fn ($value) => is_string($value) && $value !== ''), 80);
            }
        }

        return $names;
    }
}
