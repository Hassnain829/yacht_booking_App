<?php

namespace Tests\Feature\Phase10;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 10.C.5 — the admin sidebar (the user: the menu had become too much): the daily work always on top, then five
 * groups that open and close one at a time; the page's own group is open, and a closed group says how much of it is
 * waiting.
 */
class AdminSidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_work_comes_first_and_only_the_pages_own_group_is_open(): void
    {
        $admin = User::factory()->admin()->withTwoFactor()->create();
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'Boom', 'failed_at' => now()]);

        $html = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();
        $nav = Str::between($html, 'data-admin-nav>', '</nav>');
        $this->assertMatchesRegularExpression('~Dashboard.*Bookings.*Inbox.*Complaints.*Boats &amp; crew.*Money.*Trips &amp; offers.*Website.*Users &amp; settings~s', $nav);
        $this->assertSame(5, substr_count($nav, '<details name="admin-nav"'));
        $this->assertSame(0, preg_match_all('~<details[^>]*\sopen\s*>~', $nav), 'the dashboard is a daily item: every group stays closed');
        $this->assertMatchesRegularExpression('~data-nav-group="system".*?data-nav-sum class="[^"]*">1<span class="sr-only"> waiting</span>~s', $nav, 'the failed job is counted on the closed group');

        $nav = Str::between($this->get('/admin/payouts')->assertOk()->getContent(), 'data-admin-nav>', '</nav>');
        $this->assertMatchesRegularExpression('~data-nav-group="money"\s+open\s*>~', $nav);
        $this->assertSame(1, preg_match_all('~<details[^>]*\sopen\s*>~', $nav));

        $nav = Str::between($this->get('/admin/website/legal/privacy')->assertOk()->getContent(), 'data-admin-nav>', '</nav>');
        $this->assertMatchesRegularExpression('~data-nav-group="website"\s+open\s*>.*aria-current="page"\s*>.*Legal pages~s', $nav);
    }
}
