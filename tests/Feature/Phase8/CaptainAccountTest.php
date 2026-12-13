<?php

namespace Tests\Feature\Phase8;

use App\Enums\CaptainApplicationStatus;
use App\Enums\LicenseType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Captain;
use App\Models\CaptainUnavailability;
use App\Models\User;
use App\Notifications\CaptainApplicationDecided;
use App\Notifications\CaptainApplicationReceived;
use App\Notifications\CaptainInvitation;
use App\Notifications\CaptainLicenseNotice;
use App\Notifications\CaptainTeamAlert;
use App\Notifications\NewCaptainApplication;
use App\Services\CaptainAccountService;
use App\Services\MediaService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 8.1 (D19, PLAN §7.8) — captain accounts: a customer applies (license on the private disk, role set by the
 * system), the team approves with the pay rate or rejects (sensitive, emailed); the team's invite (signed link, 7 days,
 * voided by a newer one, one use); license changes after approval wait for the team; days off never cover a trip; the
 * nightly license check; the captain area is closed until approval.
 */
class CaptainAccountTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF\n";

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function application(array $overrides = []): array
    {
        return $overrides + [
            'phone' => '(312) 555-0199',
            'bio' => 'Twenty summers on Lake Michigan.',
            'years_experience' => 12,
            'languages_text' => 'English, Spanish',
            'license_type' => LicenseType::Master->value,
            'license_number' => 'ml-1234567',
            'license_expires_on' => now()->addYear()->toDateString(),
            'max_passengers_licensed' => 49,
            'license_document' => UploadedFile::fake()->createWithContent('license.pdf', self::PDF),
            'confirm' => '1',
        ];
    }

    public function test_the_apply_page_is_public_and_the_form_needs_a_verified_customer(): void
    {
        $this->get(route('captains.apply'))->assertOk()->assertSee('Create an account')->assertDontSee('Send my application');
        $this->post(route('captains.apply.store'), $this->application())->assertRedirect(route('login'));

        $owner = User::factory()->owner()->create();
        $this->actingAs($owner)->get(route('captains.apply'))->assertOk()->assertSee('This account can');
        $this->actingAs($owner)->post(route('captains.apply.store'), $this->application())->assertForbidden();

        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->post(route('captains.apply.store'), $this->application())->assertRedirect(route('verification.notice'));

        $this->assertSame(0, Captain::query()->count());
    }

    public function test_a_customer_applies_and_waits_for_the_team(): void
    {
        $user = User::factory()->create(['first_name' => 'Rosa', 'last_name' => 'Diaz', 'email' => 'rosa@example.com']);

        $this->actingAs($user)->get(route('captains.apply'))->assertOk()->assertSee('Send my application');
        $this->actingAs($user)->post(route('captains.apply.store'), $this->application([
            'role' => 'admin', 'application_status' => 'approved', 'pay_rate_cents' => 99999, 'user_id' => 999,
        ]))->assertRedirect(route('captain.dashboard'));

        $user->refresh();
        $captain = $user->captain;
        $this->assertSame(Role::Captain, $user->role);
        $this->assertSame(CaptainApplicationStatus::Pending, $captain->application_status);
        $this->assertSame('Rosa Diaz', $captain->name);
        $this->assertSame('rosa@example.com', $captain->email);
        $this->assertSame('ML-1234567', $captain->license_number);
        $this->assertSame(0, $captain->pay_rate_cents);
        $this->assertSame(['English', 'Spanish'], $captain->languages);
        $document = $captain->documents()->first();
        $this->assertSame('local', $document->disk);
        Storage::disk('local')->assertExists($document->path);
        $this->assertTrue(AuditLog::query()->where('action', 'captain.applied')->exists());
        Notification::assertSentTo($user, CaptainApplicationReceived::class);
        Notification::assertSentTo(new AnonymousNotifiable, NewCaptainApplication::class);

        // Until approved: only the application, never offers or trips.
        $this->actingAs($user)->get(route('captain.dashboard'))->assertOk()->assertSee('Your application is being reviewed');
        $this->actingAs($user)->get(route('captain.offers.index'))->assertRedirect(route('captain.dashboard'));
        $this->actingAs($user)->get(route('captain.trips.index'))->assertRedirect(route('captain.dashboard'));

        // A second application is refused (one profile per account, and the account is a captain now).
        $this->actingAs($user)->post(route('captains.apply.store'), $this->application())->assertForbidden();
        $this->assertSame(1, Captain::query()->count());
    }

    public function test_invalid_applications_are_refused(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $user = User::factory()->create();
        $cases = [
            ['license_type' => 'pirate'],
            ['license_type' => LicenseType::Oupv->value, 'max_passengers_licensed' => 12],
            ['license_expires_on' => now()->subDay()->toDateString()],
            ['license_number' => '<b>123</b>'],
            ['bio' => '<script>alert(1)</script>'],
            ['phone' => 'call me'],
            ['license_document' => UploadedFile::fake()->create('license.exe', 10, 'application/x-msdownload')],
            ['confirm' => null],
        ];
        foreach ($cases as $case) {
            $this->actingAs($user)->from(route('captains.apply'))->post(route('captains.apply.store'), $this->application($case))
                ->assertRedirect(route('captains.apply'))->assertSessionHasErrors();
        }
        $this->assertSame(0, Captain::query()->count());
        $this->assertSame(Role::Customer, $user->refresh()->role);
    }

    public function test_applying_is_rate_limited(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post(route('captains.apply.store'), $this->application(['license_type' => 'bad']));
        }
        $this->actingAs($user)->post(route('captains.apply.store'), $this->application())->assertStatus(429);
    }

    public function test_the_team_approves_with_the_pay_rate_or_rejects_with_a_reason(): void
    {
        $captain = Captain::factory()->withAccount()->pending()->create();
        $other = Captain::factory()->withAccount()->pending()->create();

        // Sensitive: the password and a reason.
        $this->actingAs($this->admin)->post(route('admin.captains.approve', $captain), ['pay_rate' => '45', 'reason' => 'License checked with the USCG.', 'password' => 'wrong', 'dialog' => 'approve-captain'])
            ->assertSessionHasErrors('password', null, 'sensitive');
        $this->actingAs($captain->user)->post(route('admin.captains.approve', $captain), ['pay_rate' => '45', 'reason' => 'License checked with the USCG.', 'password' => 'password'])->assertForbidden();

        $this->actingAs($this->admin)->post(route('admin.captains.approve', $captain), ['pay_rate' => '45.50', 'reason' => 'License checked with the USCG.', 'password' => 'password', 'dialog' => 'approve-captain'])
            ->assertRedirect(route('admin.captains.edit', $captain));
        $captain->refresh();
        $this->assertSame(CaptainApplicationStatus::Approved, $captain->application_status);
        $this->assertSame(4550, $captain->pay_rate_cents);
        Notification::assertSentTo($captain->user, CaptainApplicationDecided::class, fn ($n) => $n->approved);
        $this->assertTrue(AuditLog::query()->where('action', 'captain.approved')->where('reason', 'License checked with the USCG.')->exists());

        // Deciding twice is refused.
        $this->actingAs($this->admin)->post(route('admin.captains.reject', $captain), ['note' => 'Too late to reject this one.', 'reason' => 'Changed my mind here.', 'password' => 'password'])
            ->assertSessionHasErrors('action', null, 'sensitive');

        $this->actingAs($this->admin)->post(route('admin.captains.reject', $other), ['note' => 'The license photo is unreadable.', 'reason' => 'Document could not be read.', 'password' => 'password'])
            ->assertRedirect();
        $other->refresh();
        $this->assertSame(CaptainApplicationStatus::Rejected, $other->application_status);
        Notification::assertSentTo($other->user, CaptainApplicationDecided::class, fn ($n) => ! $n->approved && $n->reason === 'The license photo is unreadable.');
        $this->actingAs($other->user)->get(route('captain.dashboard'))->assertOk()->assertSee('The license photo is unreadable.');
        $this->actingAs($other->user)->get(route('captain.offers.index'))->assertRedirect(route('captain.dashboard'));

        $this->actingAs($this->admin)->get(route('admin.captains.index', ['status' => 'applications']))->assertOk()->assertDontSee($captain->name)->assertDontSee($other->name);
    }

    public function test_the_invite_link_sets_up_an_approved_captain_once(): void
    {
        $captain = Captain::factory()->create(['email' => 'jack@example.com', 'phone' => '(312) 555-0111']);

        $this->actingAs($this->admin)->post(route('admin.captains.invite', $captain))->assertRedirect();
        $captain->refresh();
        $this->assertNotNull($captain->invited_at);
        $url = null;
        Notification::assertSentOnDemand(CaptainInvitation::class, function ($notification, $channels, $notifiable) use (&$url) {
            $url = $notification->url;

            return $notifiable->routes['mail'] === ['jack@example.com' => $notification->captainName];
        });

        $this->post('/logout');
        $this->get($url)->assertOk()->assertSee('Set up my captain account');
        // Tampered: a 403 from the signature check.
        $this->get($url.'x')->assertForbidden();

        $this->post($url, ['first_name' => 'Jack', 'last_name' => 'Hale', 'password' => 'Sunset-Cruise-2027', 'password_confirmation' => 'Sunset-Cruise-2027', 'terms' => '1', 'email' => 'evil@example.com'])
            ->assertRedirect(route('captain.dashboard'));
        $user = User::query()->where('email', 'jack@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(Role::Captain, $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse(User::query()->where('email', 'evil@example.com')->exists());
        $captain->refresh();
        $this->assertSame($user->id, $captain->user_id);
        $this->assertSame(CaptainApplicationStatus::Approved, $captain->application_status);

        // Used once: the link is dead now.
        $this->post('/logout');
        $this->get($url)->assertNotFound();
    }

    public function test_a_newer_invite_voids_the_old_link_and_an_existing_customer_joins_by_logging_in(): void
    {
        $customer = User::factory()->create(['email' => 'mia@example.com']);
        $captain = Captain::factory()->create(['email' => 'mia@example.com']);
        $accounts = app(CaptainAccountService::class);

        $accounts->invite($captain, $this->admin);
        $old = $accounts->inviteUrl($captain->refresh());
        $this->travel(2)->seconds();
        $accounts->invite($captain, $this->admin);
        $new = $accounts->inviteUrl($captain->refresh());

        $this->get($old)->assertNotFound();
        $this->get($new)->assertOk()->assertSee('Log in to accept');
        $this->post($new, ['first_name' => 'X', 'last_name' => 'Y', 'password' => 'Sunset-Cruise-2027', 'password_confirmation' => 'Sunset-Cruise-2027', 'terms' => '1'])
            ->assertSessionHasErrors('password');

        $wrong = User::factory()->create();
        $this->actingAs($wrong)->get($new)->assertOk()->assertSee('This invite is for mia@example.com');
        $this->actingAs($wrong)->post($new, ['terms' => '1'])->assertSessionHasErrors('password');

        $this->actingAs($customer)->post($new, ['terms' => '1'])->assertRedirect(route('captain.dashboard'));
        $this->assertSame(Role::Captain, $customer->refresh()->role);
        $this->assertSame($customer->id, $captain->refresh()->user_id);

        // A captain with a login can't be invited again.
        $this->actingAs($this->admin)->post(route('admin.captains.invite', $captain))->assertSessionHasErrors('invite', null, 'invite');
    }

    public function test_invite_links_expire_after_seven_days(): void
    {
        $captain = Captain::factory()->create();
        $accounts = app(CaptainAccountService::class);
        $accounts->invite($captain, $this->admin);
        $url = $accounts->inviteUrl($captain->refresh());

        $this->travel(8)->days();
        $this->get($url)->assertForbidden();
    }

    public function test_license_changes_after_approval_wait_for_the_team(): void
    {
        $captain = Captain::factory()->withAccount()->create(['license_expires_on' => now()->addDays(10)->toDateString(), 'max_passengers_licensed' => 6, 'license_type' => LicenseType::Oupv]);
        $newExpiry = now()->addYears(5)->toDateString();

        // Text applies at once.
        $this->actingAs($captain->user)->put(route('captain.profile.update'), ['phone' => '(312) 555-0100', 'bio' => 'New bio', 'languages_text' => 'English'])
            ->assertRedirect(route('captain.profile'));
        $this->assertSame('New bio', $captain->refresh()->bio);

        // A new number needs the document; OUPV stays at 6 guests.
        $this->actingAs($captain->user)->post(route('captain.profile.license'), ['license_type' => 'oupv', 'license_number' => 'NEW-1', 'license_expires_on' => $newExpiry, 'max_passengers_licensed' => 6])
            ->assertSessionHasErrors('license_document', null, 'license');
        $this->actingAs($captain->user)->post(route('captain.profile.license'), ['license_type' => 'oupv', 'license_expires_on' => $newExpiry, 'max_passengers_licensed' => 12])
            ->assertSessionHasErrors('max_passengers_licensed', null, 'license');

        $this->actingAs($captain->user)->post(route('captain.profile.license'), [
            'license_type' => 'master', 'license_number' => 'm-777', 'license_expires_on' => $newExpiry, 'max_passengers_licensed' => 30,
            'license_document' => UploadedFile::fake()->createWithContent('renewed.pdf', self::PDF),
        ])->assertRedirect();
        $captain->refresh();
        $this->assertSame(LicenseType::Oupv, $captain->license_type, 'nothing changes before the team approves');
        $this->assertSame('M-777', $captain->license_changes['license_number']);
        Notification::assertSentOnDemand(CaptainTeamAlert::class, fn ($n) => $n->kind === CaptainTeamAlert::LICENSE_CHANGES);
        $this->assertStringNotContainsString('M-777', (string) $captain->getRawOriginal('license_changes'), 'stored encrypted');

        $this->actingAs($this->admin)->get(route('admin.captains.edit', $captain))->assertOk()->assertSee('License changes to review')->assertSee('•••• -777')->assertDontSee('M-777');
        $this->actingAs($this->admin)->post(route('admin.captains.license', $captain), ['decision' => 'approve', 'reason' => 'Renewed license checked.', 'password' => 'password'])->assertRedirect();
        $captain->refresh();
        $this->assertSame(LicenseType::Master, $captain->license_type);
        $this->assertSame('M-777', $captain->license_number);
        $this->assertSame(30, $captain->max_passengers_licensed);
        $this->assertSame($newExpiry, $captain->license_expires_on->toDateString());
        $this->assertNull($captain->license_changes);
        Notification::assertSentTo($captain->user, CaptainLicenseNotice::class, fn ($n) => $n->kind === CaptainLicenseNotice::CHANGES_APPROVED);
    }

    public function test_days_off_are_whole_chicago_days_and_never_cover_a_trip(): void
    {
        $captain = Captain::factory()->withAccount()->create();
        $tz = config('app.display_timezone');
        $day = CarbonImmutable::now($tz)->addDays(5)->startOfDay();
        Booking::factory()->at($day->setTime(18, 0)->utc())->create(['captain_id' => $captain->id]);

        $this->actingAs($captain->user)->post(route('captain.availability.store'), ['first_day' => $day->toDateString(), 'last_day' => $day->addDay()->toDateString()])
            ->assertSessionHasErrors('first_day');
        $this->actingAs($captain->user)->post(route('captain.availability.store'), ['first_day' => $day->addDays(2)->toDateString(), 'last_day' => $day->addDay()->toDateString()])
            ->assertSessionHasErrors('last_day');
        $this->actingAs($captain->user)->post(route('captain.availability.store'), ['first_day' => CarbonImmutable::now($tz)->subDay()->toDateString(), 'last_day' => CarbonImmutable::now($tz)->toDateString()])
            ->assertSessionHasErrors('first_day');

        $this->actingAs($captain->user)->post(route('captain.availability.store'), ['first_day' => $day->addDays(2)->toDateString(), 'last_day' => $day->addDays(3)->toDateString(), 'reason' => 'Wedding'])
            ->assertRedirect(route('captain.availability'));
        $off = CaptainUnavailability::query()->sole();
        $this->assertTrue($off->starts_at->equalTo($day->addDays(2)->utc()));
        $this->assertTrue($off->ends_at->equalTo($day->addDays(4)->utc()));

        // Overlapping days are refused; another captain's days → 404.
        $this->actingAs($captain->user)->post(route('captain.availability.store'), ['first_day' => $day->addDays(3)->toDateString(), 'last_day' => $day->addDays(3)->toDateString()])
            ->assertSessionHasErrors('first_day');
        $other = Captain::factory()->withAccount()->create();
        $this->actingAs($other->user)->delete(route('captain.availability.destroy', $off))->assertNotFound();
        $this->actingAs($captain->user)->delete(route('captain.availability.destroy', $off))->assertRedirect();
        $this->assertSame(0, CaptainUnavailability::query()->count());
    }

    public function test_captains_open_only_their_own_license_documents(): void
    {
        $captain = Captain::factory()->withAccount()->create();
        $other = Captain::factory()->withAccount()->create();
        $document = app(MediaService::class)->addDocument($captain, 'license', UploadedFile::fake()->createWithContent('l.pdf', self::PDF), $this->admin);

        $this->actingAs($captain->user)->get(route('files.show', $document->uuid))->assertOk();
        $this->actingAs($other->user)->get(route('files.show', $document->uuid))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('files.show', $document->uuid))->assertNotFound();
    }

    public function test_the_nightly_license_check_warns_once_per_stage(): void
    {
        $soon = Captain::factory()->withAccount()->create(['license_expires_on' => now()->addDays(20)->toDateString()]);
        $expired = Captain::factory()->withAccount()->create();
        $expired->forceFill(['license_expires_on' => now()->subDays(2)->toDateString()])->save();
        Captain::factory()->withAccount()->create(['license_expires_on' => now()->addDays(90)->toDateString()]);

        $this->artisan('captains:check-licenses')->expectsOutput('Sent 2 license notices.')->assertSuccessful();
        $this->artisan('captains:check-licenses')->expectsOutput('Sent 0 license notices.')->assertSuccessful();
        Notification::assertSentTo($soon->user, CaptainLicenseNotice::class, fn ($n) => $n->kind === CaptainLicenseNotice::EXPIRES_SOON);
        Notification::assertSentTo($expired->user, CaptainLicenseNotice::class, fn ($n) => $n->kind === CaptainLicenseNotice::EXPIRED);
        Notification::assertSentOnDemand(CaptainTeamAlert::class, fn ($n) => $n->kind === CaptainTeamAlert::LICENSE_EXPIRED);
    }

    public function test_the_captain_area_is_for_captains_only(): void
    {
        $this->get(route('captain.dashboard'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('captain.dashboard'))->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->get(route('captain.trips.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('captain.offers.index'))->assertForbidden();

        $captain = Captain::factory()->withAccount()->create();
        $this->actingAs($captain->user)->get(route('captain.dashboard'))->assertOk()->assertSee('Captain dashboard');
        foreach (['captain.offers.index', 'captain.trips.index', 'captain.availability', 'captain.profile', 'captain.notifications'] as $page) {
            $this->actingAs($captain->user)->get(route($page))->assertOk();
        }
        // A captain account can't list boats (one role per account).
        $this->actingAs($captain->user)->post(route('listing.store'))->assertForbidden();
    }
}
