<?php

namespace App\Support\Demo;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;

/**
 * Phase 1 stand-in for the admin inbox (config/demo_admin.php) — the last admin screen on demo data, until the
 * contact form and inbox are built (Phase 9). Everything else on the admin screens reads the database (7.6).
 */
class DemoAdmin
{
    private CarbonImmutable $now;

    public function __construct()
    {
        $this->now = CarbonImmutable::now(config('app.display_timezone'));
    }

    public function now(): CarbonImmutable
    {
        return $this->now;
    }

    /** @return Collection<int, Fluent> */
    public function messages(): Collection
    {
        return collect(config('demo_admin.messages'))->map(fn (array $m) => new Fluent([...$m, 'received_at' => $this->now->subHours($m['hours_ago'])]));
    }
}
