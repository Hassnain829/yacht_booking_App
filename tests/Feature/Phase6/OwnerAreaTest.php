<?php

namespace Tests\Feature\Phase6;

use App\Enums\BoatStatus;
use App\Enums\BookingItemType;
use App\Enums\BookingStatus;
use App\Enums\Payee;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\User;
use App\Services\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 6.6 — the owner area on real data: the dashboard's numbers, the bookings on the owner's boats (the guest as
 * "First L.", never their phone or email — D24) with what the owner earns (their lines less our commission on the
 * charter), and only their own boats' trips.
 */
class OwnerAreaTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Boat $boat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-05-03 09:00:00', 'America/Chicago'));
        $this->owner = User::factory()->owner()->create(['first_name' => 'Marcus', 'last_name' => 'Reed']);
        $this->boat = Boat::factory()->ownedBy($this->owner)->create(['status' => BoatStatus::Published, 'title' => 'Lake Breeze']);
    }

    /** A paid trip on the boat: $1,000 charter + $100 cleaning to the owner, $255 captain + $90 tax to the platform. */
    private function trip(string $startsAt, BookingStatus $status = BookingStatus::Confirmed, ?Boat $boat = null): Booking
    {
        $booking = Booking::factory()->at(CarbonImmutable::parse($startsAt, 'America/Chicago')->utc())->create([
            'boat_id' => ($boat ?? $this->boat)->id, 'status' => $status, 'contact_first_name' => 'Jordan', 'contact_last_name' => 'Taylor',
            'contact_email' => 'jordan.private@example.com', 'contact_phone' => '(312) 555-0199', 'amount_paid_cents' => 144500, 'total_cents' => 144500,
            'cancelled_by_role' => $status === BookingStatus::Cancelled ? 'customer' : null,
        ]);
        foreach ([[BookingItemType::Charter, 100000, Payee::Owner], [BookingItemType::Cleaning, 10000, Payee::Owner], [BookingItemType::Captain, 25500, Payee::Platform], [BookingItemType::Tax, 9000, Payee::Platform]] as $i => [$type, $cents, $payee]) {
            BookingItem::query()->forceCreate(['booking_id' => $booking->id, 'type' => $type, 'label' => $type->value, 'quantity' => 1, 'unit_amount_cents' => $cents, 'amount_cents' => $cents, 'payee' => $payee, 'sort' => $i]);
        }

        return $booking;
    }

    public function test_the_owner_sees_their_trips_and_earnings_but_never_the_guests_contact(): void
    {
        $upcoming = $this->trip('2027-05-10 18:00');
        $done = $this->trip('2027-04-20 12:00', BookingStatus::Completed);
        $this->trip('2027-04-25 12:00', BookingStatus::Cancelled);
        $this->trip('2027-05-11 12:00', boat: Boat::factory()->create()); // a house boat's trip

        $page = $this->actingAs($this->owner)->get('/owner/bookings')->assertOk()->assertSee($upcoming->reference)->assertSee('Booked by Jordan T.')
            ->assertSee('$900')->assertDontSee($done->reference);
        $page->assertDontSee('jordan.private@example.com')->assertDontSee('555-0199');
        $this->get('/owner/bookings?tab=past')->assertSee($done->reference)->assertSee('Available');
        $this->get('/owner/bookings?tab=cancelled')->assertSee('Cancelled by the guest');

        // Since 7.3 the dashboard's earnings are the ledger's: the trip that ran (1,000 − 20% + 100), not the upcoming one.
        $this->get('/owner')->assertOk()->assertSee('Marcus Reed')->assertSee('You have 1 upcoming booking.')->assertSee('$0.00');
        app(LedgerService::class)->recordBooking($done);
        app(LedgerService::class)->recordBooking($upcoming);
        $this->get('/owner')->assertOk()->assertSee('$900.00');
        $calendar = $this->get('/owner/calendar')->assertOk();
        $this->assertStringContainsString($upcoming->reference, html_entity_decode($calendar->getContent(), ENT_QUOTES));
        $this->assertStringNotContainsString('jordan.private', $calendar->getContent());
    }

    public function test_another_owners_trips_stay_private(): void
    {
        $mine = $this->trip('2027-05-10 18:00');
        $this->actingAs(User::factory()->owner()->create())->get('/owner/bookings')->assertOk()->assertDontSee($mine->reference);
        $this->get('/owner/calendar?boat='.$this->boat->ulid)->assertOk()->assertSee('Your calendar opens after approval');
    }
}
