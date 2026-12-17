<?php

namespace Tests\Feature\Phase10;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 10.B.2 — Settings in tabs: the open tab is a display choice kept in the address after saving (whitelisted,
 * never saved), a tab with an error opens first, and every number has a place for its live example.
 */
class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->withTwoFactor()->create();
    }

    /** @param  array<string, mixed>  $overrides  @return array<string, mixed> */
    private function settings(array $overrides = []): array
    {
        return array_merge([
            'tax_rate' => '9', 'weekend_markup' => '15', 'hold_minutes' => 15, 'gratuity_options' => [0, 15, 18, 20], 'default_gratuity' => 18,
            'commission' => '25', 'payout_delay_hours' => 72, 'complaint_window_hours' => 72, 'min_withdrawal' => '50.00',
            'captain_offer_hours' => 24, 'captain_release_hours' => 48, 'captain_ack_reminder_hours' => 12, 'captain_turnaround_minutes' => 30,
            'extension_cutoff_minutes' => 30, 'extension_hold_minutes' => 10, 'extension_max_trip_hours' => 8,
            'business_name' => 'Chicago Yacht Booking', 'business_email' => 'hello@chicagoyachtbooking.com', 'business_phone' => '(312) 555-0148',
            'business_office' => 'DuSable Harbor, Chicago, IL 60601', 'business_hours' => 'Daily 8:00 AM – 9:00 PM', 'business_tagline' => 'Private yacht charters.',
            'reason' => 'Commission review for the season.', 'password' => 'password',
        ], $overrides);
    }

    public function test_saving_comes_back_to_the_same_tab_and_a_made_up_tab_is_ignored(): void
    {
        $this->actingAs($this->admin)->put('/admin/settings', $this->settings(['tab' => 'owners']))->assertRedirect('/admin/settings?tab=owners');
        $this->get('/admin/settings?tab=owners')->assertOk()
            ->assertSee('aria-controls="panel-owners" aria-selected="true"', false)
            ->assertSee('aria-controls="panel-booking" aria-selected="false"', false);

        $this->put('/admin/settings', $this->settings(['tab' => '<script>', 'commission' => '24']))->assertRedirect('/admin/settings');
        $this->put('/admin/settings', $this->settings(['tab' => 'booking', 'commission' => '23']))->assertRedirect('/admin/settings'); // the first tab needs no address
        $this->get('/admin/settings?tab=nope')->assertOk()->assertSee('aria-controls="panel-booking" aria-selected="true"', false);
    }

    public function test_the_tab_with_an_error_opens_first_and_shows_how_many(): void
    {
        $this->actingAs($this->admin)->from('/admin/settings')->put('/admin/settings', $this->settings(['captain_offer_hours' => 500, 'tab' => 'booking']))
            ->assertRedirect('/admin/settings');

        $this->get('/admin/settings')->assertOk()
            ->assertSee('aria-controls="panel-captains" aria-selected="true"', false)
            ->assertSee('1<span class="sr-only"> error</span>', false)
            ->assertSee('data-field-error id="set-captain_offer_hours-error"', false);
    }

    public function test_every_number_has_a_live_example_and_the_business_tab_says_what_is_used(): void
    {
        $html = $this->actingAs($this->admin)->get('/admin/settings')->assertOk()
            ->assertSee('Team alerts (new bookings, refunds, reports, captain changes) and contact form messages also go here')->assertSee('A change shows on the website as soon as you save.')
            ->assertSee('data-setting-row', false)->assertSee('Change')
            ->assertSee('data-page="admin-settings"', false)->getContent();

        foreach (['tax_rate', 'weekend_markup', 'hold_minutes', 'commission', 'payout_delay_hours', 'complaint_window_hours', 'min_withdrawal',
            'captain_offer_hours', 'captain_release_hours', 'captain_ack_reminder_hours', 'captain_turnaround_minutes',
            'extension_cutoff_minutes', 'extension_hold_minutes', 'extension_max_trip_hours', 'gratuity'] as $name) {
            $this->assertStringContainsString('data-example-for="'.$name.'"', $html, $name);
        }
    }
}
