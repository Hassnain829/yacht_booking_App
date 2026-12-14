<?php

namespace Tests\Feature\Phase9;

use App\Actions\Booking\CancelBooking;
use App\Enums\RefundReason;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Notifications\ContactAutoReply;
use App\Notifications\NewBookingReceived;
use App\Notifications\OwnerBookingNotice;
use App\Notifications\TripOffered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 9.3 (PLAN §11) — the branded email layout (HTML + plain text), the owners' and the team's bell (every email an
 * owner gets and every team alert, mirrored; guests and captains untouched), the owner's new-booking / cancelled
 * emails (first name only, D24), the admin's "resend confirmation", and the failed jobs screen (retry / delete).
 */
class EmailsAndBellTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function ownerTrip(User $owner): Booking
    {
        return Booking::factory()->create([
            'boat_id' => Boat::factory()->ownedBy($owner)->create(['title' => 'The Azure'])->id,
            'contact_first_name' => 'Gina', 'contact_last_name' => 'Linetti', 'contact_email' => 'gina.secret@example.com', 'contact_phone' => '(312) 555-0777',
        ]);
    }

    public function test_emails_carry_the_brand_in_html_and_plain_text(): void
    {
        $mail = (new ContactAutoReply((new ContactMessage)->forceFill(['name' => 'Jane Smith', 'email' => 'jane@example.com', 'message' => 'Can we bring a cake?'])))
            ->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();

        $this->assertStringContainsString('class="brand-name"', $html);
        $this->assertStringContainsString('DuSable Harbor, Chicago, IL 60601', $html);
        $this->assertStringContainsString('#07111e', $html); // the navy button, inlined
        $this->assertStringNotContainsString('laravel.com/img', $html);
        $text = app(Markdown::class)->renderText($mail->markdown, $mail->data());
        $this->assertStringContainsString('Chicago Yacht Booking', (string) $text);
    }

    public function test_owners_and_admins_get_every_email_in_their_bell_guests_and_captains_do_not(): void
    {
        $owner = User::factory()->owner()->create();
        $otherAdmin = User::factory()->admin()->create();
        $suspended = User::factory()->admin()->create(['status' => UserStatus::Suspended]);
        $trip = $this->ownerTrip($owner);

        $owner->notify(new OwnerBookingNotice($trip, OwnerBookingNotice::BOOKED));
        $note = $owner->notifications()->sole();
        $this->assertSame('New booking: The Azure · '.$trip->starts_at->setTimezone(config('app.display_timezone'))->format('M j'), $note->data['title']);
        $this->assertSame('The Azure was just booked and paid in full.', $note->data['body']);
        $this->assertSame(route('owner.bookings.index'), $note->data['url']);

        Notification::route('mail', 'hello@chicagoyachtbooking.com')->notify(new NewBookingReceived($trip));
        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(1, $otherAdmin->notifications()->count());
        $this->assertSame(0, $suspended->notifications()->count());

        Notification::route('mail', 'someone@example.com')->notify(new NewBookingReceived($trip)); // not the business inbox
        $customer = User::factory()->create();
        $customer->notify(new OwnerBookingNotice($trip, OwnerBookingNotice::BOOKED));
        $this->assertSame([1, 0], [$this->admin->notifications()->count(), $customer->notifications()->count()]);
    }

    public function test_the_owner_hears_about_a_cancellation_with_the_guests_first_name_only(): void
    {
        Notification::fake();
        $owner = User::factory()->owner()->create();
        $trip = $this->ownerTrip($owner);
        app(CancelBooking::class)->byAdmin($trip, $this->admin, RefundReason::Weather, 'none', null, false, 'Storm on the lake', 'cancel-key-0000000009');

        Notification::assertSentTo($owner, OwnerBookingNotice::class, function (OwnerBookingNotice $n) use ($owner) {
            $text = implode("\n", $n->toMail($owner)->introLines);

            return $n->kind === OwnerBookingNotice::CANCELLED && str_contains($text, 'Gina') && ! str_contains($text, 'Linetti')
                && ! str_contains($text, 'gina.secret') && ! str_contains($text, '555-0777');
        });
    }

    public function test_the_bell_pages_and_mark_all_as_read(): void
    {
        $owner = User::factory()->owner()->create();
        $owner->notify(new OwnerBookingNotice($this->ownerTrip($owner), OwnerBookingNotice::BOOKED));

        $this->get(route('owner.notifications'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('owner.notifications'))->assertForbidden();
        $this->actingAs($owner)->get(route('owner.dashboard'))->assertOk()->assertSee('Notifications (1 unread)');
        $this->get(route('owner.notifications'))->assertOk()->assertSee('New booking: The Azure');
        $this->post(route('owner.notifications.read'))->assertRedirect(route('owner.notifications'));
        $this->assertSame(0, $owner->unreadNotifications()->count());

        Notification::route('mail', 'hello@chicagoyachtbooking.com')->notify(new NewBookingReceived(Booking::factory()->create()));
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Notifications (1 unread)');
        $this->get(route('admin.notifications'))->assertOk()->assertSee('New booking');
        $this->actingAs($owner)->get(route('admin.notifications'))->assertForbidden();
    }

    public function test_the_admin_resends_the_confirmation(): void
    {
        Notification::fake();
        $trip = Booking::factory()->create(['contact_email' => 'gina@example.com', 'contact_first_name' => 'Gina', 'contact_last_name' => 'Linetti']);

        $this->actingAs(User::factory()->owner()->create())->post(route('admin.bookings.resend', $trip->reference))->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.bookings.resend', $trip->reference))->assertRedirect(route('admin.bookings.show', $trip->reference));
        Notification::assertSentOnDemand(BookingConfirmed::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === ['gina@example.com' => 'Gina Linetti']);
        $this->assertTrue(AuditLog::query()->where('action', 'booking.confirmation_resent')->exists());

        $hold = Booking::factory()->hold()->create(['contact_email' => 'x@example.com']);
        $this->post(route('admin.bookings.resend', $hold->reference))->assertNotFound();
    }

    public function test_failed_jobs_are_listed_and_can_be_retried_or_deleted(): void
    {
        $row = fn () => DB::table('failed_jobs')->insert(['uuid' => $uuid = (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['displayName' => TripOffered::class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => []]),
            'exception' => "Symfony\\Component\\Mailer\\Exception\\TransportException: Connection refused\n#0 trace…", 'failed_at' => now()]) ? $uuid : null;
        $first = $row();
        $second = $row();

        $this->actingAs(User::factory()->owner()->create())->get(route('admin.failed-jobs.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.failed-jobs.index'))->assertOk()->assertSee('TripOffered')->assertSee('Connection refused')->assertDontSee('#0 trace');

        $this->post(route('admin.failed-jobs.retry', $first))->assertRedirect(route('admin.failed-jobs.index'));
        $this->assertSame([1, 1], [DB::table('failed_jobs')->count(), DB::table('jobs')->count()]);
        $this->delete(route('admin.failed-jobs.destroy', $second))->assertRedirect(route('admin.failed-jobs.index'));
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->delete(route('admin.failed-jobs.destroy', $second))->assertNotFound();
    }
}
