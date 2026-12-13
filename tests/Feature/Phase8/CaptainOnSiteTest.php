<?php

namespace Tests\Feature\Phase8;

use App\Models\Captain;
use App\Models\User;
use App\Services\PublicCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Phase 8.1 on the public site: the About page crew is the captains the admin shows on the site (approved, switched
 * on, `is_public`, not in the Trash — only name, photo, license kind, years and a short bio), and the ways to apply:
 * the footer, the sign-up page (sign up → verify → back on the form) and a customer's account menus.
 */
class CaptainOnSiteTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Harbor-Sunset-2026';

    public function test_the_about_page_shows_only_the_captains_the_admin_shows_on_the_site(): void
    {
        $shown = Captain::factory()->create(['name' => 'Capt. Maria Lopez', 'bio' => 'Knows the Playpen like her backyard.', 'years_experience' => 18, 'phone' => '(312) 555-0172', 'license_number' => 'MML-3390117']);
        Captain::factory()->create(['name' => 'Capt. Hidden Hal', 'is_public' => false]);
        Captain::factory()->inactive()->create(['name' => 'Capt. Off Olga']);
        Captain::factory()->withAccount()->pending()->create(['name' => 'Capt. Pending Pete']);
        Captain::factory()->create(['name' => 'Capt. Trashed Tom'])->delete();

        $this->get('/about')->assertOk()
            ->assertSee('Captains who love this lake')
            ->assertSee('Capt. Maria Lopez')->assertSee('USCG Master · 18 years')->assertSee('Knows the Playpen like her backyard.')
            ->assertSee('>ML</span>', false)
            ->assertDontSee('Capt. Hidden Hal')->assertDontSee('Capt. Off Olga')->assertDontSee('Capt. Pending Pete')->assertDontSee('Capt. Trashed Tom')
            ->assertDontSee($shown->email)->assertDontSee('(312) 555-0172')->assertDontSee('MML-3390117');

        // The admin's change shows at once (the cached catalog is cleared by the captain's model events).
        $shown->update(['is_public' => false]);
        $this->get('/about')->assertOk()->assertDontSee('Capt. Maria Lopez')->assertDontSee('Captains who love this lake');
    }

    public function test_the_captain_photo_replaces_the_initials(): void
    {
        Captain::factory()->create(['name' => 'Capt. Ray Smith', 'photo_path' => 'captains/ray.webp']);

        $this->get('/about')->assertOk()->assertSee('src="'.asset('storage/captains/ray.webp').'"', false)->assertDontSee('>RS</span>', false);
        $this->assertSame('RS', app(PublicCatalog::class)->crew()->sole()->initials);
    }

    public function test_the_footer_and_the_sign_up_page_link_to_the_application(): void
    {
        $apply = route('captains.apply');

        $this->get('/')->assertOk()->assertSee('href="'.$apply.'"', false)->assertSee('Become a Captain');
        $this->get('/register')->assertOk()->assertSee('Licensed captain?')->assertSee('href="'.$apply.'"', false);
    }

    public function test_only_a_customer_gets_become_a_captain_in_the_account_menus(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertSee('Become a captain');

        foreach ([User::factory()->owner()->create(), User::factory()->captain()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->get('/')->assertOk()->assertDontSee('Become a captain');
        }
    }

    public function test_signing_up_from_the_application_ends_on_the_form(): void
    {
        Notification::fake();

        $this->get(route('captains.apply'))->assertOk()->assertSee('Create an account');
        $this->post('/register', [
            'first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com', 'phone' => '(312) 555-0199',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'terms' => '1',
        ])->assertRedirect(route('captains.apply'));

        // Not verified yet: the page asks for the email link and remembers to come back after it.
        $user = User::sole();
        $this->get(route('captains.apply'))->assertOk()->assertSee('Confirm your email first');

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($url)->assertRedirect(route('captains.apply'));
        $this->get(route('captains.apply'))->assertOk()->assertSee('Send my application');
    }

    public function test_a_verified_customer_visiting_the_form_keeps_their_usual_redirects(): void
    {
        $this->actingAs(User::factory()->create())->get(route('captains.apply'))->assertOk();
        $this->assertNull(session('url.intended'));
    }
}
