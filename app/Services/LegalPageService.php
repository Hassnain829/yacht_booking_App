<?php

namespace App\Services;

use App\Models\CancellationPolicy;
use App\Models\LegalPageVersion;
use App\Models\User;
use App\Support\LegalMarkdown;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The legal pages (10.C.5): Terms of Service, Privacy Policy and the Cancellation Policy, edited in Admin → Website →
 * Legal pages. Each save adds a version (`legal_page_versions`, append-only); the newest is on the website, the
 * earlier ones stay in the page's history. Until a page is first saved the website shows the designed draft
 * (DEFAULTS + resources/legal/{page}.md), and the first save records that draft as the first version.
 *
 * The text is simple Markdown (App\Support\LegalMarkdown: no HTML, safe links) with placeholders for details that
 * live elsewhere — {email}, {phone}… from Settings → Business details, {policies} from Catalog → Cancellation
 * policies — so the pages never fall out of step with them.
 */
class LegalPageService
{
    public const CACHE_PREFIX = 'legal.page.v1.';

    /** @var array<string, array{label: string, route: string, image: string, description: string}> */
    public const PAGES = [
        'terms' => ['label' => 'Terms of Service', 'route' => 'legal.terms', 'image' => 'images/chicago-navy-pier.jpg', 'description' => 'The terms for booking yacht charters and listing boats on Chicago Yacht Booking.'],
        'privacy' => ['label' => 'Privacy Policy', 'route' => 'legal.privacy', 'image' => 'images/chicago-architecture.jpg', 'description' => 'What personal information Chicago Yacht Booking collects, how we use it and the choices you have.'],
        'cancellation' => ['label' => 'Cancellation Policy', 'route' => 'legal.cancellation', 'image' => 'images/chicago-river-boats.jpg', 'description' => 'How cancellations and refunds work for yacht charters booked with Chicago Yacht Booking: Flexible, Moderate and Strict policies, weather cancellations and owner cancellations.'],
    ];

    /** The designed draft's heading, intro and date (its text is resources/legal/{page}.md). */
    public const DEFAULTS = [
        'terms' => ['heading' => 'Terms of *Service*', 'intro' => 'The rules for booking a charter or listing your boat with us — in plain English.', 'updated_on' => '2026-11-21'],
        'privacy' => ['heading' => 'Privacy *Policy*', 'intro' => 'We collect only what we need to run your trip — and we never sell your information.', 'updated_on' => '2026-11-21'],
        'cancellation' => ['heading' => 'Cancellation *Policy*', 'intro' => "Plans change. Here's exactly what you get back, and when — no surprises.", 'updated_on' => '2026-11-21'],
    ];

    /** The placeholders the admin can write, and what each one shows. */
    public const TOKENS = [
        'business' => 'Your business name',
        'domain' => 'Your website address',
        'email' => 'Your email, as a link',
        'phone' => 'Your phone number, as a link',
        'office' => 'Your office address',
        'contact' => 'Email, phone and office as a list (empty ones are left out)',
        'policies' => 'The cancellation policies as a table, with their rules — on a line of its own',
    ];

    /**
     * The page as it is on the website now.
     *
     * @return array{heading: string, intro: string, body: string, updated_on: string, version: ?string, saved_at: ?string, saved_by: ?string}
     */
    public function current(string $page): array
    {
        $this->check($page);
        $saved = rescue(fn () => Cache::rememberForever(self::CACHE_PREFIX.$page, function () use ($page): ?array {
            $latest = $this->latest($page);

            return $latest === null ? null : [
                'heading' => $latest->heading,
                'intro' => $latest->intro,
                'body' => $latest->body,
                'updated_on' => $latest->updated_on->toDateString(),
                'version' => $latest->ulid,
                'saved_at' => $latest->created_at?->toIso8601String(),
                'saved_by' => $latest->user?->name,
            ];
        }), null, report: false);

        return is_array($saved) ? $saved : $this->draft($page);
    }

    /**
     * The designed draft of a page (before anyone saved it).
     *
     * @return array{heading: string, intro: string, body: string, updated_on: string, version: null, saved_at: null, saved_by: null}
     */
    public function draft(string $page): array
    {
        $this->check($page);

        return self::DEFAULTS[$page] + [
            'body' => rtrim(str_replace("\r\n", "\n", (string) file_get_contents(resource_path("legal/{$page}.md")))),
            'version' => null,
            'saved_at' => null,
            'saved_by' => null,
        ];
    }

    /**
     * The page's text as HTML, with the placeholders filled in, and its sections for "On this page".
     *
     * @return array{html: HtmlString, toc: array<string, string>}
     */
    public function render(string $body): array
    {
        return LegalMarkdown::render($body, $this->tokens());
    }

    /**
     * Saves a new version when the heading, intro or text changed (null when nothing did). `$newDate` moves "Last
     * updated" to today (Chicago); otherwise the date stays — for a typo fix. `$base` is the version the form was
     * opened on: if someone else saved since, nothing is saved and the admin is told (their text comes back).
     *
     * @param  array{heading: string, intro: string, body: string}  $values
     *
     * @throws ValidationException
     */
    public function save(string $page, array $values, bool $newDate, ?string $base, User $actor): ?LegalPageVersion
    {
        $this->check($page);

        $version = Cache::lock('legal-page:'.$page, 10)->block(5, fn () => DB::transaction(function () use ($page, $values, $newDate, $base, $actor): ?LegalPageVersion {
            $latest = $this->latest($page);
            if (($latest?->ulid ?? '') !== ($base ?? '')) {
                $when = $latest?->created_at?->timezone(config('app.display_timezone'))->format('M j, g:i A');
                throw ValidationException::withMessages([
                    'body' => 'Someone saved this page while you were editing'.($when ? " ({$when})" : '').'. Your text is still here — check their version under History, then press Save changes again to replace it.',
                ]);
            }

            $before = $latest === null ? $this->draft($page) : ['heading' => $latest->heading, 'intro' => $latest->intro, 'body' => $latest->body, 'updated_on' => $latest->updated_on->toDateString()];
            $changed = array_values(array_filter(['heading', 'intro', 'body'], fn (string $key) => $before[$key] !== $values[$key]));
            if ($changed === []) {
                return null;
            }

            if ($latest === null) {
                // The first save keeps the designed draft as the first version, so the history starts with it.
                LegalPageVersion::create(['page' => $page, 'heading' => $before['heading'], 'intro' => $before['intro'], 'body' => $before['body'], 'updated_on' => $before['updated_on'], 'user_id' => null]);
            }

            $updatedOn = $newDate ? CarbonImmutable::now(config('app.display_timezone'))->toDateString() : $before['updated_on'];
            $version = LegalPageVersion::create([
                'page' => $page,
                'heading' => $values['heading'],
                'intro' => $values['intro'],
                'body' => $values['body'],
                'updated_on' => $updatedOn,
                'user_id' => $actor->getKey(),
            ]);

            // The log says what changed; the full texts are the versions themselves.
            $describe = fn (array $content): array => ['page' => $page]
                + array_intersect_key($content, array_flip(array_diff($changed, ['body'])))
                + (in_array('body', $changed, true) ? ['text' => number_format(mb_strlen($content['body'])).' characters'] : [])
                + ($updatedOn !== $before['updated_on'] ? ['last_updated' => $content['updated_on']] : []);
            app(AuditService::class)->record('legal_page.updated', $version, $describe($before), $describe($values + ['updated_on' => $updatedOn]), null, $actor);

            return $version;
        }));

        Cache::forget(self::CACHE_PREFIX.$page);

        return $version;
    }

    /**
     * The page's saved versions, newest first.
     *
     * @return Collection<int, LegalPageVersion>
     */
    public function versions(string $page, int $limit = 20): Collection
    {
        $this->check($page);

        return LegalPageVersion::query()->with('user:id,name')->where('page', $page)->orderByDesc('id')->limit($limit)->get();
    }

    /**
     * What each placeholder becomes (Markdown): the business details from Settings, the policies from the catalog.
     *
     * @return array<string, string>
     */
    public function tokens(): array
    {
        $site = site();
        $email = (string) ($site['email'] ?? '');
        $phone = (string) ($site['phone'] ?? '');
        $tokens = [
            'business' => LegalMarkdown::escape((string) ($site['name'] ?? '')),
            'domain' => LegalMarkdown::escape((string) ($site['domain'] ?? '')),
            'email' => $email === '' ? '' : '['.LegalMarkdown::escape($email).'](<mailto:'.$email.'>)',
            'phone' => $phone === '' ? '' : '['.LegalMarkdown::escape($phone).'](tel:'.preg_replace('/[^0-9+]/', '', (string) ($site['phone_href'] ?? $phone)).')',
            'office' => LegalMarkdown::escape((string) ($site['office'] ?? '')),
        ];
        $tokens['contact'] = collect(['Email' => $tokens['email'], 'Phone' => $tokens['phone'], 'Office' => $tokens['office']])
            ->filter(fn (string $value) => $value !== '')
            ->map(fn (string $value, string $label) => "- **{$label}:** {$value}")
            ->prepend('')->push('')->implode("\n");
        $tokens['policies'] = $this->policiesMarkdown();

        return $tokens;
    }

    /** The policies guests can get, as a table (from each one's refund rules) and their own sentences under it. */
    private function policiesMarkdown(): string
    {
        $policies = rescue(fn () => CancellationPolicy::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get(), collect(), report: false);
        if ($policies->isEmpty()) {
            return '';
        }

        $span = fn (int $hours): string => $hours >= 48 && $hours % 24 === 0 ? ($hours / 24).' days' : $hours.' hours';
        $rows = ['| Policy | Full refund | Partial refund | No refund |', '| --- | --- | --- | --- |'];
        $points = [];
        foreach ($policies as $policy) {
            $rules = collect($policy->rules ?? [])
                ->map(fn (array $rule) => ['hours' => max(0, (int) ($rule['min_hours_before'] ?? 0)), 'pct' => max(0, min(100, (int) ($rule['refund_pct'] ?? 0)))])
                ->sortByDesc('hours')->values();

            $fullHours = $rules->where('pct', '>=', 100)->min('hours');
            $full = match (true) {
                $fullHours === null => '—',
                $fullHours === 0 => 'Any time before the start',
                default => $span($fullHours).($fullHours >= 48 && $fullHours % 24 === 0 ? " ({$fullHours} hours)" : '').' or more before the start',
            };

            $partial = $rules->map(function (array $rule, int $i) use ($rules, $span): ?string {
                if ($rule['pct'] <= 0 || $rule['pct'] >= 100) {
                    return null;
                }
                $upper = $i > 0 ? $rules[$i - 1]['hours'] : null;

                return $rule['pct'].'% '.match (true) {
                    $upper === null => $span($rule['hours']).' or more before',
                    $rule['hours'] === 0 => 'under '.$span($upper).' before',
                    $rule['hours'] >= 48 && $rule['hours'] % 24 === 0 && $upper % 24 === 0 => 'from '.($rule['hours'] / 24).' to '.$span($upper).' before',
                    default => 'from '.$span($rule['hours']).' to '.$span($upper).' before',
                };
            })->filter()->implode('; ') ?: '—';

            $lowest = $rules->where('pct', '>', 0)->min('hours');
            $none = match (true) {
                $lowest === null => 'Any time',
                $lowest === 0 => '—',
                default => 'Less than '.$span($lowest).' before',
            };

            $name = LegalMarkdown::escape((string) $policy->name);
            $rows[] = "| **{$name}** | {$full} | {$partial} | {$none} |";
            $sentences = collect($policy->points ?? [])->filter(fn ($point) => is_string($point) && trim($point) !== '')->map(fn (string $point) => LegalMarkdown::escape($point))->implode(' ');
            if ($sentences !== '') {
                $points[] = "- **{$name}:** {$sentences}";
            }
        }

        return "\n\n".implode("\n", $rows)."\n\n".implode("\n", $points)."\n\n";
    }

    private function latest(string $page): ?LegalPageVersion
    {
        return LegalPageVersion::query()->with('user:id,name')->where('page', $page)->orderByDesc('id')->first();
    }

    private function check(string $page): void
    {
        if (! isset(self::PAGES[$page])) {
            throw new InvalidArgumentException("Unknown legal page: {$page}");
        }
    }
}
