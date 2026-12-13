<?php

namespace Tests\Feature\Phase8;

use App\Actions\Booking\CancelBooking;
use App\Enums\CaptainOfferStatus;
use App\Enums\CaptainSource;
use App\Enums\RefundReason;
use App\Models\Booking;
use App\Models\Captain;
use App\Models\CaptainTripOffer;
use App\Models\User;
use App\Notifications\CaptainTripReminder;
use App\Notifications\TripAssigned;
use App\Notifications\TripCancelledForCaptain;
use App\Notifications\TripChanged;
use App\Notifications\TripOfferClosed;
use App\Notifications\TripReminder;
use App\Notifications\TripUnassigned;
use App\Notifications\UnstaffedTripsDigest;
use App\Notifications\YourCaptain;
use App\Services\BookingService;
use App\Services\CaptainOfferService;
use App\Services\TripReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Phase 8.3 (PLAN §7.8, §11) — captains are told about every change (confirmation + .ics, notes changed, cancelled
 * with a calendar cancel, offer withdrawn by email, giving a trip back), the guest learns who their captain is and
 * gets the 24-hour reminder with the captain card, the captain gets theirs (reference only, R6), the team gets the
 * morning list of unstaffed trips and the action list counts offers that ran out and trips not acknowledged.
 */
class CaptainNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    private function trip(?CarbonImmutable $startsAt = null, array $attributes = []): Booking
    {
        return Booking::factory()->at($startsAt ?? CarbonImmutable::now()->addDays(10)->setTime(23, 0))->create($attributes + [
            'contact_first_name' => 'Gina',
            'contact_last_name' => 'Linetti',
            'contact_email' => 'gina.secret@example.com',
            'contact_phone' => '(312) 555-0777',
            'customer_notes' => 'Private note from the guest',
        ]);
    }

    private function captain(array $attributes = []): Captain
    {
        return Captain::factory()->withAccount()->create($attributes + ['pay_rate_cents' => 5000, 'bio' => 'Twelve summers on the lake.', 'years_experience' => 12]);
    }

    private function offers(): CaptainOfferService
    {
        return app(CaptainOfferService::class);
    }

    public function test_the_winner_gets_a_confirmation_with_a_calendar_file_and_the_guest_meets_their_captain(): void
    {
        $trip = $this->trip();
        $winner = $this->captain(['name' => 'Capt. Amy Santiago']);
        $other = $this->captain();
        $this->offers()->request($trip, $this->admin, null, 24);
        $this->offers()->accept(CaptainTripOffer::query()->where('captain_id', $winner->id)->sole(), $winner);

        Notification::assertSentTo($winner->user, TripAssigned::class, function (TripAssigned $notification) use ($winner, $trip) {
            $mail = $notification->toMail($winner->user);
            $ics = $mail->rawAttachments[0]['data'] ?? '';

            return $notification->accepted && str_contains($mail->subject, 'Trip confirmed')
                && str_contains($ics, 'METHOD:PUBLISH') && str_contains($ics, $trip->reference) && str_contains($ics, 'UID:captain-'.$trip->ulid)
                && ! str_contains($ics, 'Linetti') && ! str_contains($ics, 'gina.secret');
        });
        Notification::assertSentTo($other->user, TripOfferClosed::class, fn (TripOfferClosed $n) => $n->via($other->user) === ['database']); // "filled": bell only
        Notification::assertSentOnDemand(YourCaptain::class, function (YourCaptain $notification, array $channels, AnonymousNotifiable $notifiable) {
            $text = implode("\n", $notification->toMail($notifiable)->introLines);

            return $notifiable->routes['mail'] === ['gina.secret@example.com' => 'Gina Linetti'] && str_contains($text, 'Capt. Amy Santiago') && str_contains($text, 'Twelve summers');
        });
        $this->assertSame(15000, $trip->refresh()->captain_pay_cents, 'the offer\'s pay is kept on the booking');
    }

    public function test_a_direct_assignment_keeps_its_pay_and_the_guest_is_told_again_on_a_new_captain(): void
    {
        $trip = $this->trip();
        $first = $this->captain();
        $this->offers()->assign($trip, $first, $this->admin);
        $first->forceFill(['pay_rate_cents' => 9900])->save(); // a new rate counts for trips given from now on
        $this->assertSame(15000, $trip->refresh()->captain_pay_cents);

        $second = $this->captain(['pay_rate_cents' => 6000]);
        $this->offers()->assign($trip, $second, $this->admin);

        $this->assertSame(18000, $trip->refresh()->captain_pay_cents);
        Notification::assertSentTo($second->user, TripAssigned::class, fn (TripAssigned $n) => ! $n->accepted && str_contains($n->toMail($second->user)->rawAttachments[0]['data'], 'BEGIN:VEVENT'));
        Notification::assertSentTo($first->user, TripUnassigned::class);
        Notification::assertSentOnDemandTimes(YourCaptain::class, 2);
    }

    public function test_a_cancelled_trip_tells_its_captain_and_withdraws_open_offers_by_email(): void
    {
        $assigned = $this->trip();
        $captain = $this->captain();
        $this->offers()->assign($assigned, $captain, $this->admin);
        app(CancelBooking::class)->byAdmin($assigned, $this->admin, RefundReason::Weather, 'none', null, false, 'Storm on the lake', 'cancel-key-0000000001');

        Notification::assertSentTo($captain->user, TripCancelledForCaptain::class, function (TripCancelledForCaptain $n) use ($captain) {
            $ics = $n->toMail($captain->user)->rawAttachments[0]['data'];

            return str_contains($ics, 'METHOD:CANCEL') && str_contains($ics, 'STATUS:CANCELLED');
        });

        $offered = $this->trip(CarbonImmutable::now()->addDays(12)->setTime(23, 0));
        $holder = $this->captain();
        $this->offers()->request($offered, $this->admin, null, 24);
        app(CancelBooking::class)->byAdmin($offered, $this->admin, RefundReason::Weather, 'none', null, false, 'Storm on the lake', 'cancel-key-0000000002');

        $this->assertSame(CaptainOfferStatus::Withdrawn, CaptainTripOffer::query()->where('booking_id', $offered->id)->where('captain_id', $holder->id)->sole()->status);
        Notification::assertSentTo($holder->user, TripOfferClosed::class, fn (TripOfferClosed $n) => $n->via($holder->user) === ['mail', 'database']
            && str_contains($n->toMail($holder->user)->subject, 'withdrawn'));
        $this->actingAs($captain->user)->get(route('captain.trips.show', $assigned))->assertNotFound();
    }

    public function test_changed_notes_and_a_trip_given_back_are_told_to_the_captain(): void
    {
        $trip = $this->trip();
        $captain = $this->captain();
        $this->offers()->assign($trip, $captain, $this->admin);

        app(BookingService::class)->updateNotes($trip->refresh(), ['admin_notes' => 'internal only', 'captain_notes' => null], $this->admin);
        Notification::assertNotSentTo($captain->user, TripChanged::class);
        app(BookingService::class)->updateNotes($trip->refresh(), ['admin_notes' => 'internal only', 'captain_notes' => 'Meet at Gate 3.'], $this->admin);
        Notification::assertSentTo($captain->user, TripChanged::class, fn (TripChanged $n) => in_array('**Notes from our team:** Meet at Gate 3.', $n->toMail($captain->user)->introLines, true));

        $this->offers()->release($trip->refresh(), $captain, 'Family emergency, sorry.');
        Notification::assertSentTo($captain->user, TripUnassigned::class, fn (TripUnassigned $n) => $n->released);
    }

    public function test_the_24_hour_reminders_go_once_to_the_guest_and_the_captain(): void
    {
        $this->travelTo(CarbonImmutable::now()->subDays(3));
        $trip = $this->trip(CarbonImmutable::now()->addDays(3)->addHours(20));
        $captain = $this->captain(['name' => 'Capt. Ray Holt']);
        $this->offers()->assign($trip, $captain, $this->admin);
        $lastMinute = $this->trip(CarbonImmutable::now()->addDays(3)->addHours(22), ['captain_source' => CaptainSource::Owner]);
        $this->travelBack();
        $lastMinute->forceFill(['confirmed_at' => CarbonImmutable::now()->subHour()])->save(); // booked inside the 24 hours
        $later = $this->trip(CarbonImmutable::now()->addDays(2));

        $sent = app(TripReminderService::class)->sendDue();

        $this->assertSame(['guests' => 1, 'captains' => 1], $sent);
        Notification::assertSentOnDemand(TripReminder::class, function (TripReminder $n, array $channels, AnonymousNotifiable $notifiable) use ($trip) {
            $text = implode("\n", $n->toMail($notifiable)->introLines);

            return $n->booking->is($trip) && str_contains($text, 'Capt. Ray Holt') && str_contains($text, $trip->reference) && ! str_contains($text, $n->booking->captain->email);
        });
        Notification::assertSentTo($captain->user, CaptainTripReminder::class, function (CaptainTripReminder $n) use ($captain) {
            $text = implode("\n", $n->toMail($captain->user)->introLines);

            return ! str_contains($text, 'Linetti') && ! str_contains($text, '555-0777');
        });
        $this->assertNotNull($lastMinute->refresh()->guest_reminded_at, 'marked, no second email');
        $this->assertNull($later->refresh()->guest_reminded_at);

        $this->assertSame(['guests' => 0, 'captains' => 0], app(TripReminderService::class)->sendDue(), 'once each');
        $this->artisan('bookings:remind')->assertSuccessful();
    }

    public function test_the_owner_captains_in_the_guest_reminder(): void
    {
        $this->travelTo(CarbonImmutable::now()->subDays(3));
        $trip = $this->trip(CarbonImmutable::now()->addDays(3)->addHours(20), ['captain_source' => CaptainSource::Owner]);
        $this->travelBack();

        app(TripReminderService::class)->sendDue();

        Notification::assertSentOnDemand(TripReminder::class, fn (TripReminder $n, array $c, AnonymousNotifiable $notifiable) => $n->booking->is($trip)
            && in_array('**Your captain:** the boat\'s owner captains this trip.', $n->toMail($notifiable)->introLines, true));
    }

    public function test_the_team_gets_the_morning_list_and_the_action_list_counts(): void
    {
        $soon = $this->trip(CarbonImmutable::now()->addDays(3));
        $this->trip(CarbonImmutable::now()->addDays(20));
        $this->trip(CarbonImmutable::now()->addDays(2), ['captain_source' => CaptainSource::Owner]);

        $this->assertSame(1, app(TripReminderService::class)->unstaffedDigest());
        Notification::assertSentOnDemand(UnstaffedTripsDigest::class, fn (UnstaffedTripsDigest $n) => $n->bookings->pluck('id')->all() === [$soon->id]);
        $this->artisan('captains:unstaffed-digest')->assertSuccessful();

        // An offer that ran out with no captain; a trip given directly and not acknowledged.
        $captain = $this->captain();
        $this->offers()->request($soon, $this->admin, null, 1);
        CaptainTripOffer::query()->update(['expires_at' => CarbonImmutable::now()->subMinute()]);
        $this->offers()->expireOffers();
        $unacked = $this->trip(CarbonImmutable::now()->addDays(5));
        $this->offers()->assign($unacked, $captain, $this->admin);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Offers expired, no captain')->assertSee('Trips not acknowledged');
        $this->get(route('admin.bookings.index', ['captain' => 'expired']))->assertOk()->assertSee($soon->reference)->assertDontSee($unacked->reference);
        $this->get(route('admin.bookings.index', ['captain' => 'unacknowledged']))->assertOk()->assertSee($unacked->reference)->assertDontSee($soon->reference);
    }

    public function test_the_guest_trip_page_shows_the_captain_card(): void
    {
        $guest = User::factory()->create();
        $trip = $this->trip(attributes: ['customer_id' => $guest->id]);
        $this->get(route('account.trips.show', $trip))->assertRedirect(); // guest of the site: log in first
        $this->actingAs($guest)->get(route('account.trips.show', $trip))->assertOk()->assertSee('We\'re assigning a licensed USCG captain', false);

        $captain = $this->captain(['name' => 'Capt. Amy Santiago']);
        $this->offers()->assign($trip, $captain, $this->admin);
        $this->get(route('account.trips.show', $trip))->assertOk()->assertSee('Capt. Amy Santiago')->assertSee('Twelve summers on the lake.')
            ->assertDontSee($captain->email)->assertDontSee('captain texts');

        $owners = $this->trip(attributes: ['customer_id' => $guest->id, 'captain_source' => CaptainSource::Owner]);
        $this->get(route('account.trips.show', $owners))->assertOk()->assertSee('The boat\'s owner, a licensed captain, drives this trip.', false)
            ->assertDontSee('We\'re assigning', false);
    }
}
