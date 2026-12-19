<?php

namespace Tests\Feature\Phase10;

use App\Enums\BookingStatus;
use App\Enums\LedgerAccount;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\PaymentIntentStatus;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\Admin\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 10.E — Admin → Reports and the audit log's dates and download. Money counts the day it moved (payments,
 * refunds, commission as the ledger has it), trips the day they were booked or run (cancelled ones apart); periods
 * come only from the whitelist (bad dates fall back and say so); downloads carry no guest contact details and keep
 * text from turning into spreadsheet formulas; only admins get in.
 */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 18:00', 'America/Chicago'));
        $this->admin = User::factory()->admin()->withTwoFactor()->create();
        $this->owner = User::factory()->create();
    }

    /** A paid trip: booked at `$bookedAt` (Chicago), paid in full that moment, our commission written then. */
    private function trip(Boat $boat, string $bookedAt, string $startsAt, int $totalCents, int $commissionCents, array $attributes = []): Booking
    {
        $booked = CarbonImmutable::parse($bookedAt, 'America/Chicago')->utc();
        $starts = CarbonImmutable::parse($startsAt, 'America/Chicago')->utc();
        $booking = Booking::factory()->for($boat)->at($starts, $attributes['hours'] ?? 3)->create([
            'confirmed_at' => $booked, 'total_cents' => $totalCents, 'subtotal_cents' => $totalCents, 'amount_paid_cents' => $totalCents,
            'contact_email' => 'guest@example.com', 'contact_phone' => '+13125550100',
        ] + $attributes);
        (new Payment)->forceFill([
            'booking_id' => $booking->id, 'provider' => 'fake', 'amount_cents' => $totalCents, 'fee_cents' => (int) round($totalCents * 0.03),
            'status' => PaymentIntentStatus::Succeeded, 'paid_at' => $booked, 'idempotency_key' => (string) Str::uuid(),
        ])->save();
        if ($commissionCents > 0) {
            $entry = (new LedgerEntry)->forceFill([
                'account_type' => LedgerAccount::Owner, 'account_id' => $this->owner->id, 'booking_id' => $booking->id,
                'type' => LedgerEntryType::Commission, 'amount_cents' => -$commissionCents, 'status' => LedgerEntryStatus::Pending,
                'description' => 'Commission', 'idempotency_key' => 'booking:'.$booking->id.':commission',
            ]);
            $entry->created_at = $booked;
            $entry->save();
        }

        return $booking;
    }

    /** @return array{0: Boat, 1: Boat} */
    private function seedTrips(): array
    {
        $azure = Boat::factory()->create(['title' => 'Azure']);
        $breeze = Boat::factory()->create(['title' => 'Breeze']);

        // This month: one trip still on, one cancelled and partly refunded.
        $this->trip($azure, '2026-12-03 10:00', '2026-12-20 18:00', 100_000, 20_000, ['tax_cents' => 9_000, 'guests' => 6, 'heard_from' => 'Google']);
        $cancelled = $this->trip($breeze, '2026-12-10 09:00', '2026-12-22 12:00', 50_000, 0, ['heard_from' => 'Instagram', 'amount_refunded_cents' => 45_000]);
        $cancelled->forceFill(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()])->save();
        Refund::factory()->succeeded()->create(['booking_id' => $cancelled->id, 'amount_cents' => 45_000, 'refunded_at' => CarbonImmutable::parse('2026-12-12 11:00', 'America/Chicago')->utc()]);
        // Last month (booked), running this month.
        $this->trip($azure, '2026-11-20 15:00', '2026-12-02 17:00', 80_000, 16_000, ['guests' => 10, 'heard_from' => 'Google']);
        // A hold never paid: never counted.
        Booking::factory()->for($azure)->hold()->create(['total_cents' => 99_999]);

        return [$azure, $breeze];
    }

    public function test_the_report_adds_up_money_and_trips_for_the_period(): void
    {
        $this->seedTrips();

        $view = $this->actingAs($this->admin)->get('/admin/reports')->assertOk()->assertViewHas('report');
        $report = $view->viewData('report');

        $this->assertSame(['received' => 150_000, 'payments' => 2, 'fees' => 4_500, 'refunded' => 45_000, 'net' => 105_000, 'commission' => 20_000], $report['money']);
        // December so far (to the 15th) against November 1–15, like with like: the Nov 20 booking isn't in it.
        $this->assertSame('Nov 1 – Nov 15, 2026', $report['compare']['label']);
        $this->assertSame(['received' => 0, 'commission' => 0, 'booked' => 0, 'value' => 0], $report['compare']['before']);
        $this->assertSame(2, $report['trips']['booked']);
        $this->assertSame(1, $report['trips']['cancelled']);
        $this->assertSame(100_000, $report['trips']['value'], 'the cancelled trip is counted apart');
        $this->assertSame(9_000, $report['trips']['tax']);
        $this->assertSame([['name' => 'Azure', 'trips' => 1, 'hours' => 3, 'guests' => 6, 'value' => 100_000, 'commission' => 20_000]], $report['boats']);
        $this->assertSame([['name' => 'Google', 'trips' => 1, 'value' => 100_000]], $report['heard']);
        $this->assertSame(1, collect($report['weekdays'])->firstWhere('name', 'Sunday')['trips'], 'Dec 20, 2026 is a Sunday');
        $this->assertCount(31, $report['chart']['buckets']);
        $this->assertNull($view->viewData('changes')['received'], 'nothing to compare with');

        // Dec 1–15 against the 15 days before (Nov 16–30), which hold the Nov 20 trip.
        $custom = $this->get('/admin/reports?period=custom&from=2026-12-01&to=2026-12-15')->assertOk();
        $this->assertSame('Nov 16 – Nov 30, 2026', $custom->viewData('report')['compare']['label']);
        $this->assertSame(['received' => '+88%', 'commission' => '+25%', 'booked' => '+100%', 'value' => '+25%'], $custom->viewData('changes'));
        // A whole month against the whole month before.
        $this->assertSame('Oct 1 – Oct 31, 2026', $this->get('/admin/reports?period=last-month')->viewData('report')['compare']['label']);

        $view->assertSee('$1,500')->assertSee('Azure')->assertDontSee('guest@example.com');

        // By the day the trips run: the November booking's December trip counts too.
        $byTrip = $this->get('/admin/reports?period=this-month&by=trip')->assertOk()->viewData('report');
        $this->assertSame(3, $byTrip['trips']['booked']);
        $this->assertSame(180_000, $byTrip['trips']['value']);
        $this->assertSame(150_000, $byTrip['money']['received'], 'money still counts the day it moved');
    }

    public function test_periods_come_from_the_whitelist(): void
    {
        $now = CarbonImmutable::now();
        $period = fn (string $preset, string $from = '', string $to = '') => ReportPeriod::make($preset, $from, $to, 'booked', $now);

        $this->assertSame(['2026-11-01', '2026-11-30'], [$period('last-month')->from->toDateString(), $period('last-month')->to->toDateString()]);
        $this->assertSame(['2026-11-16', '2026-12-15'], [$period('last-30')->from->toDateString(), $period('last-30')->to->toDateString()]);
        $this->assertSame(['2025-01-01', '2025-12-31'], [$period('last-year')->from->toDateString(), $period('last-year')->to->toDateString()]);
        $this->assertSame(['2026-12-05', '2026-12-09', null], [$period('custom', '2026-12-05', '2026-12-09')->from->toDateString(), $period('custom', '2026-12-05', '2026-12-09')->to->toDateString(), $period('custom', '2026-12-05', '2026-12-09')->problem]);
        $this->assertSame('America/Chicago', $period('this-month')->from->timezoneName);

        foreach ([['2026-12-09', '2026-12-05'], ['2026-02-31', '2026-03-05'], ['2019-12-31', '2020-01-05'], ['2023-01-01', '2026-01-01'], ["2026-12-01' OR 1=1", '2026-12-05']] as [$from, $to]) {
            $bad = $period('custom', $from, $to);
            $this->assertSame('this-month', $bad->preset, "{$from} – {$to}");
            $this->assertNotNull($bad->problem);
        }

        $this->actingAs($this->admin)->get('/admin/reports?period=custom&from=2026-12-09&to=2026-12-01')->assertOk()->assertSee('Showing this month instead');
        $this->get('/admin/reports?period=everything&by=owner_id')->assertOk()->assertViewHas('period', fn (ReportPeriod $p) => $p->preset === 'this-month' && $p->by === 'booked');
        $this->get('/admin/reports?period[]=x&from[]=y')->assertOk();
    }

    public function test_only_admins_see_reports_and_downloads(): void
    {
        $this->get('/admin/reports')->assertRedirect('/login');
        $this->get('/admin/reports/export')->assertRedirect('/login');

        foreach ([User::factory()->create(), User::factory()->owner()->create()] as $user) {
            $this->actingAs($user)->get('/admin/reports')->assertForbidden();
            $this->actingAs($user)->get('/admin/reports/export?type=trips')->assertForbidden();
            $this->actingAs($user)->get('/admin/audit-log/export')->assertForbidden();
        }

        $this->actingAs($this->admin)->get('/admin/reports')->assertOk()->assertSee('Nothing in this period');
    }

    public function test_csv_downloads_have_the_period_and_no_guest_contact_details(): void
    {
        [$azure] = $this->seedTrips();
        $azure->forceFill(['title' => '=HYPERLINK("http://evil.test")'])->save();
        $this->actingAs($this->admin);

        $trips = $this->get('/admin/reports/export?type=trips&period=this-month')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($trips))));
        $this->assertCount(3, $lines, 'a header and the two trips booked this month');
        $this->assertStringStartsWith('Reference,"Booked (Chicago)"', $lines[0]);
        $this->assertStringContainsString("'=HYPERLINK", $trips, 'a formula stays text');
        $this->assertStringContainsString('1000.00', $trips);
        $this->assertStringNotContainsString('guest@example.com', $trips);
        $this->assertStringNotContainsString('5550100', $trips);

        $daily = $this->get('/admin/reports/export?type=daily&period=custom&from=2026-12-01&to=2026-12-15')->assertOk()->streamedContent();
        $this->assertCount(16, array_filter(explode("\n", trim($daily))), 'a header and one row a day');
        $this->assertStringContainsString('2026-12-12,0.00,450.00,0.00,0', $daily);

        $boats = $this->get('/admin/reports/export?type=boats&period=this-month')->assertOk()->streamedContent();
        $this->assertStringContainsString('1000.00,200.00', $boats);

        // An unknown type is the trips download, never an error.
        $this->get('/admin/reports/export?type=../../etc/passwd')->assertOk()->assertDownload('trips-2026-12-01-to-2026-12-31.csv');
    }

    public function test_downloads_are_rate_limited(): void
    {
        $this->actingAs($this->admin);
        for ($i = 0; $i < 60; $i++) {
            $this->get('/admin/reports/export?type=boats')->assertOk();
        }
        $this->get('/admin/reports/export?type=boats')->assertTooManyRequests();
    }

    public function test_the_audit_log_filters_by_date_and_area_and_downloads_the_same_entries(): void
    {
        $booking = Booking::factory()->create();
        $old = (new AuditLog)->forceFill(['user_id' => $this->admin->id, 'action' => 'booking.notes_updated', 'subject_type' => 'booking', 'subject_id' => $booking->id, 'reason' => 'Old note', 'before' => [], 'after' => ['notes' => 'x']]);
        $old->created_at = CarbonImmutable::parse('2026-11-02 12:00', 'America/Chicago')->utc();
        $old->save();
        $new = (new AuditLog)->forceFill(['user_id' => $this->admin->id, 'action' => 'booking.status_changed', 'subject_type' => 'booking', 'subject_id' => $booking->id, 'reason' => '=cmd|calc', 'before' => ['status' => 'confirmed'], 'after' => ['status' => 'cancelled']]);
        $new->created_at = CarbonImmutable::parse('2026-12-14 12:00', 'America/Chicago')->utc();
        $new->save();
        (new AuditLog)->forceFill(['user_id' => null, 'action' => 'settings.updated', 'reason' => null])->save();

        $this->actingAs($this->admin)->get('/admin/audit-log?area=booking&from=2026-12-01&to=2026-12-31')->assertOk()
            ->assertSee('Booking status changed')->assertSee($booking->reference)->assertDontSee('Old note');
        $this->get('/admin/audit-log?area=nope&from=yesterday')->assertOk()->assertSee('Old note')->assertSee('Settings updated');

        $csv = $this->get('/admin/audit-log/export?area=booking&from=2026-12-01')->assertOk()->streamedContent();
        $this->assertStringContainsString('booking.status_changed', $csv);
        $this->assertStringContainsString("'=cmd|calc", $csv, 'a formula stays text');
        $this->assertStringContainsString('status: confirmed → cancelled', $csv);
        $this->assertStringContainsString($booking->reference, $csv);
        $this->assertStringNotContainsString('booking.notes_updated', $csv);
        $this->assertStringNotContainsString('settings.updated', $csv);
    }

    public function test_the_sidebar_and_dashboard_lead_to_reports(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee(route('admin.reports.index'), false)
            ->assertSee('Reports');
        $html = $this->get('/admin/reports')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<details[^>]*data-nav-group="money"[^>]*\sopen\s*>~', $html, 'the Money group is open on Reports');
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertSame(1, preg_match_all('~href="'.preg_quote(route('admin.reports.index'), '~').'"[^>]*aria-current="page"~', $html));
        $this->assertTrue(Str::contains($html, ['Trips CSV', 'Money by day CSV', 'Boats CSV']), 'the CSV buttons');
    }
}
