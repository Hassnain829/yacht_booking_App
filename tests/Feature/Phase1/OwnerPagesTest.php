<?php

namespace Tests\Feature\Phase1;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 1.4 — owner screens (demo owner, no login yet). Phase 2 adds: guest → login, customer → 403/redirect.
 * My boats and the List Your Boat wizard are real since 6.1 / 6.2; the dashboard, bookings and calendar since 6.6
 * (tests in Phase6); earnings and payouts since 7.1 / 7.2 (tests in Phase7). Complaints stay demo until 7.4.
 */
class OwnerPagesTest extends TestCase
{
    use RefreshDatabase;

    private const APPROVED = '01JDQ7M3K8R2V5X9C4B6N0P1TA';

    private const DRAFT = '01JDQ7M3K8R2V5X9C4B6N0P1TC';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-14 10:00:00', 'America/Chicago'));
        $this->actingAs(User::factory()->owner()->create()); // the owner area needs an owner login (Phase 2.3)
    }

    /** @return array<string, array{0: string, 1: string, 2: list<string>}> */
    public static function pages(): array
    {
        return [
            'dashboard' => ['/owner', 'Dashboard', ['Owner dashboard', 'Completed bookings', 'List a new boat']], // real since 6.6
            'boats' => ['/owner/boats', 'My boats', ['listed a boat yet', 'List a new boat']], // real since 6.1: Phase6/ListingStartTest
            'bookings' => ['/owner/bookings', 'Bookings', ['Upcoming trips', 'No upcoming bookings']], // real since 6.6: Phase6/OwnerAreaTest
            'calendar' => ['/owner/calendar', 'Calendar', ['Your calendar opens after approval']],
            'earnings' => ['/owner/earnings', 'Earnings', ['How earnings work', 'Statement', 'first trip']], // real since 7.2: Phase7/LedgerTest
            'payouts' => ['/owner/payouts', 'Payouts', ['Request a withdrawal', 'Turn on two-factor login', 'No payouts yet']], // real since 7.1: Phase7/PayoutAccountTest
            'complaints' => ['/owner/complaints', 'Complaints', ['Cleanliness', 'Send response', '$150.00 deducted']],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('pages')]
    public function test_owner_page_renders_with_its_nav_item_active(string $url, string $navLabel, array $expected): void
    {
        $response = $this->get($url)->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
        foreach ($expected as $text) {
            $response->assertSee($text, false);
        }

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>'.preg_quote($navLabel, '/').'</', $html);
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)[^>]*>/i', $html, 'No inline <script> (CSP)');
        $this->assertDoesNotMatchRegularExpression('/\sstyle="/i', $html, 'No inline style attributes (CSP)');
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+="/i', $html, 'No inline event handlers');
    }

    public function test_dashboard_without_boats_invites_the_owner_to_list_one(): void
    {
        $this->get('/owner')->assertOk()->assertSee('listed a boat yet')->assertSee('$0.00');
        $this->get('/owner/boats')->assertOk()->assertSee('listed a boat yet');
        $this->get('/owner/calendar')->assertOk()->assertSee('Your calendar opens after approval');
    }

    public function test_booking_tabs_are_whitelisted(): void
    {
        $this->get('/owner/bookings?tab=%3Cscript%3E')->assertOk()->assertSee('No upcoming bookings')->assertDontSee('<script>', false);
        $this->get('/owner/bookings?tab[]=past')->assertOk()->assertSee('No upcoming bookings');
        $this->get('/owner/bookings?tab=cancelled')->assertOk()->assertSee('No cancelled bookings');
        $this->get('/owner/calendar?boat[]=x')->assertOk();
    }

    public function test_guest_text_in_complaints_is_escaped(): void
    {
        $complaints = config('demo_owner.complaints');
        $complaints[0]['description'] = '<img src=x onerror=alert(1)>';
        config(['demo_owner.complaints' => $complaints]);

        $this->get('/owner/complaints')->assertOk()->assertDontSee('<img src=x', false)->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);
    }

    public function test_dev_only_owner_links_point_to_real_routes(): void
    {
        $this->get('/owner')->assertSee(route('owner.calendar'), false)->assertSee(route('owner.earnings'), false)->assertSee(route('owner.payouts.index'), false);
    }
}
