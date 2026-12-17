<?php

namespace Tests\Feature\Phase10;

use App\Models\User;
use App\Services\SettingsService;
use App\Support\SiteInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPublicCatalog;
use Tests\TestCase;

/**
 * Phase 10.C.1 — the business details guests see come from Admin → Settings → Business details (site(), SiteInfo):
 * the footer, the Contact page and its "Open now", the social buttons (only the networks with a link, only links to
 * that network). An empty detail is hidden, not shown blank.
 */
class SiteInfoTest extends TestCase
{
    use RefreshDatabase, SeedsPublicCatalog;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPublicCatalog();
        $this->admin = User::factory()->admin()->withTwoFactor()->create();
    }

    /** @param  array<string, mixed>  $overrides  @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'tax_rate' => '9', 'weekend_markup' => '15', 'hold_minutes' => 15, 'gratuity_options' => [0, 15, 18, 20], 'default_gratuity' => 18,
            'commission' => '20', 'payout_delay_hours' => 72, 'complaint_window_hours' => 72, 'min_withdrawal' => '50.00',
            'captain_offer_hours' => 24, 'captain_release_hours' => 48, 'captain_ack_reminder_hours' => 12, 'captain_turnaround_minutes' => 30,
            'extension_cutoff_minutes' => 30, 'extension_hold_minutes' => 10, 'extension_max_trip_hours' => 8,
            'business_name' => 'Lakefront Charters', 'business_email' => 'Crew@Lakefront.example', 'business_phone' => '(773) 555-0199',
            'business_office' => '', 'business_hours' => '', 'business_tagline' => 'Boats, captains and the lake.',
            'business_opens' => '09:30', 'business_closes' => '18:00',
            'social_instagram' => 'https://www.instagram.com/lakefront.charters', 'social_facebook' => '', 'social_youtube' => '',
            'reason' => 'New phone number and Instagram page.', 'password' => 'password',
        ], $overrides);
    }

    public function test_the_website_shows_the_business_details_saved_in_settings(): void
    {
        $this->get('/')->assertOk()->assertSee('(312) 555-0148')->assertSee('tel:+13125550148', false)
            ->assertDontSee('aria-label="Instagram"', false); // no link saved yet: no button

        $this->actingAs($this->admin)->put('/admin/settings', $this->form())->assertRedirect('/admin/settings');
        $this->assertSame('crew@lakefront.example', app(SettingsService::class)->get('business_email'));

        $this->get('/')->assertOk()
            ->assertSee('(773) 555-0199')->assertSee('tel:+17735550199', false)->assertDontSee('(312) 555-0148')
            ->assertSee('Lakefront Charters')->assertSee('Boats, captains and the lake.')
            ->assertSee('href="https://www.instagram.com/lakefront.charters"', false)->assertSee('@lakefront.charters')
            ->assertDontSee('aria-label="Facebook"', false)->assertDontSee('DuSable Harbor, Chicago, IL 60601');

        $this->travelTo(now('America/Chicago')->setTime(20, 0)); // after closing (18:00)
        $this->get('/contact')->assertOk()->assertSee('crew@lakefront.example')->assertDontSee('output=embed', false) // no office: no map
            ->assertSee('Closed now · we reply from 9:30 AM Chicago time');
    }

    public function test_social_links_only_go_to_their_own_network_and_closing_comes_after_opening(): void
    {
        $this->actingAs($this->admin)->from('/admin/settings')->put('/admin/settings', $this->form([
            'social_instagram' => 'https://evil.example/instagram.com/x',
            'social_facebook' => 'javascript:alert(1)',
            'social_youtube' => 'http://youtube.com/c/us',
            'business_closes' => '09:00',
        ]))->assertRedirect('/admin/settings')->assertSessionHasErrors(['social_instagram', 'social_facebook', 'social_youtube', 'business_closes']);

        $this->assertSame('', app(SettingsService::class)->get('social_instagram'), 'nothing saved');
    }

    public function test_a_form_without_the_new_fields_leaves_them_as_they_are(): void
    {
        app(SettingsService::class)->update(['social_youtube' => 'https://youtube.com/@lakefront'], $this->admin, 'Channel link.');
        $form = $this->form();
        unset($form['social_youtube'], $form['business_opens'], $form['business_closes']);

        $this->actingAs($this->admin)->put('/admin/settings', $form)->assertRedirect('/admin/settings');
        $this->assertSame(['https://youtube.com/@lakefront', '08:00'], [site('social')['youtube'], site('opens')]);
    }

    public function test_phone_links_and_handles(): void
    {
        $this->assertSame('+13125550148', SiteInfo::phoneHref('(312) 555-0148'));
        $this->assertSame('+13125550148', SiteInfo::phoneHref('1 312 555 0148'));
        $this->assertSame('+442071234567', SiteInfo::phoneHref('+44 20 7123 4567'));
        $this->assertSame('chicagoyachts', SiteInfo::handle('https://www.instagram.com/chicagoyachts/'));
    }
}
