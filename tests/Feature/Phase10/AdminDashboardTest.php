<?php

namespace Tests\Feature\Phase10;

use App\Enums\PaymentIntentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Support\Admin\DashboardTrend;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 10.B.1 — the redesigned admin dashboard: the last 30 days (DashboardTrend, by Chicago day), the next 7 days'
 * trips, and "Needs attention" as a to-do list (most urgent first, each with what to do; nothing waiting as chips).
 */
class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Chicago';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-05-14 10:00:00', self::TZ));
        $this->admin = User::factory()->admin()->withTwoFactor()->create();
    }

    private function payment(int $cents, string $paidAtChicago, PaymentIntentStatus $status = PaymentIntentStatus::Succeeded): void
    {
        $at = CarbonImmutable::parse($paidAtChicago, self::TZ)->utc(); // stored in UTC, as the app does
        $booking = Booking::factory()->create(['confirmed_at' => $at]);
        tap((new Payment)->forceFill([
            'booking_id' => $booking->id, 'provider' => 'fake', 'provider_intent_id' => 'pi_'.Str::random(10), 'amount_cents' => $cents, 'fee_cents' => 0,
            'status' => $status, 'paid_at' => $at, 'idempotency_key' => (string) Str::uuid(),
        ]))->save();
    }

    public function test_the_last_30_days_are_counted_by_chicago_day_against_the_30_days_before(): void
    {
        $this->payment(50000, '2027-05-14 09:00');        // today
        $this->payment(20000, '2027-05-13 23:30');        // yesterday late evening in Chicago (already the 14th in UTC)
        $this->payment(10000, '2027-04-15 00:30');        // the first of the 30 days
        $this->payment(70000, '2027-04-14 23:00');        // the day before: the previous 30 days
        $this->payment(99900, '2027-05-12 12:00', PaymentIntentStatus::Failed); // not money received

        $trend = app(DashboardTrend::class)->build();

        $this->assertCount(30, $trend['days']);
        $this->assertSame(['2027-04-15', '2027-05-14'], [$trend['days'][0]['date'], $trend['days'][29]['date']]);
        $this->assertSame(80000, $trend['revenue']);
        $this->assertSame(70000, $trend['previous_revenue']);
        $this->assertSame(50000, $trend['max_revenue']);
        $this->assertSame(20000, $trend['days'][28]['revenue'], 'counted on the Chicago day, not the UTC one');
        $this->assertSame(4, $trend['bookings'], 'trips booked in the 30 days (the failed payment\'s trip included: it is the booking that counts)');
        $this->assertSame('+14%', DashboardTrend::change(80000, 70000));
        $this->assertSame('−50%', DashboardTrend::change(5, 10));
        $this->assertNull(DashboardTrend::change(5, 0));
    }

    public function test_the_dashboard_shows_the_to_do_list_the_chart_and_the_next_7_days(): void
    {
        $this->payment(50000, '2027-05-14 09:00');
        $tomorrow = Booking::factory()->at(CarbonImmutable::parse('2027-05-15 18:00', self::TZ)->utc())->create(['contact_first_name' => 'Jordan', 'contact_last_name' => 'Taylor']);
        $later = Booking::factory()->at(CarbonImmutable::parse('2027-05-25 18:00', self::TZ)->utc())->create();
        $cancelled = Booking::factory()->at(CarbonImmutable::parse('2027-05-16 18:00', self::TZ)->utc())->cancelled()->create();

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();

        $response->assertSee('Needs attention')->assertSee('Trips without a captain')
            ->assertSee('Upcoming trips that still need a captain — send offers or assign one.')
            ->assertSee('Nothing waiting')->assertSee('Refunds to approve') // a zero count is a chip, still listed
            ->assertSee('Last 30 days')->assertSee('Fri, Apr 30') // the chart's middle label (day 16 of 30)
            ->assertSee('Next 7 days')->assertSee($tomorrow->reference, false)->assertSee('Tomorrow · May 15')->assertSee('Jordan Taylor')
            ->assertDontSee($later->reference, false)->assertDontSee($cancelled->reference, false);

        $this->assertSame(1, $response->viewData('agenda')->count(), 'confirmed trips in the next 7 days only');
        $this->assertSame(50000, $response->viewData('trend')['revenue']);
    }

    public function test_with_nothing_waiting_the_dashboard_says_all_clear(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee("You're all caught up", false)->assertSee('Everything is up to date')
            ->assertSee('No confirmed trips in the next 7 days.')->assertSee('nothing to compare with yet');
    }
}
