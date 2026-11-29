<?php

namespace Tests\Feature\Phase5;

use App\Actions\Booking\CancelBooking;
use App\Models\Boat;
use App\Models\Refund;
use App\Models\User;
use App\Services\PublicCatalog;
use App\Services\ReceiptService;
use App\Services\RefundService;
use App\Support\StartTimes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\MakesBookings;
use Tests\Concerns\SeedsPublicCatalog;
use Tests\TestCase;

/**
 * Phase 5.5 — the receipt PDF: the guest's own paid trip (anyone else's is a 404, an unpaid hold has none), the
 * admin's copy, every price line, the card, the refunds and what was paid in the end.
 */
class ReceiptTest extends TestCase
{
    use MakesBookings, RefreshDatabase, SeedsPublicCatalog;

    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-05-03 10:00:00', 'America/Chicago'));
        $this->seedPublicCatalog();
        $azure = Boat::query()->where('slug', 'azure')->sole();
        $azure->forceFill(['allow_multiple_bookings' => true])->save();
        foreach (range(0, 6) as $day) {
            $azure->availabilityRules()->create(['weekday' => $day, 'is_open' => true, 'start_times' => StartTimes::defaults()]);
        }
        PublicCatalog::flush();
        $this->guest = User::factory()->create(['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com']);
    }

    public function test_the_guest_downloads_the_receipt_of_their_paid_trip(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12');

        $response = $this->actingAs($this->guest)->get("/account/trips/{$trip->ulid}/receipt")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString("receipt-{$trip->reference}.pdf", (string) $response->headers->get('Content-Disposition'));
        $this->get("/account/trips/{$trip->ulid}")->assertSee(route('account.trips.receipt', $trip), false)->assertSee('Receipt (PDF)');

        $html = app(ReceiptService::class)->html($trip->fresh());
        foreach ([$trip->reference, 'Billed to', 'Yacht charter', 'Licensed USCG captain', 'Visa •••• 4242', 'Paid in full', money($trip->total_cents, 'always')] as $text) {
            $this->assertStringContainsString(e($text), $html);
        }
    }

    public function test_refunds_show_on_the_receipt(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12');
        app(CancelBooking::class)->byGuest($trip, $this->guest, 'plans', null, (string) Str::uuid());
        app(RefundService::class)->approve(Refund::query()->sole(), User::factory()->admin()->create(), 50000, 'Half back, agreed by phone.');

        $html = app(ReceiptService::class)->html($trip->fresh());
        $this->assertStringContainsString('Refund to card', $html);
        $this->assertStringContainsString('−$500.00', $html);
        $this->assertStringContainsString('Net paid', $html);
        $this->assertStringContainsString(e(money($trip->total_cents - 50000, 'always')), $html);
        $this->assertStringContainsString('Cancelled', $html);
    }

    public function test_only_the_guest_and_the_admin_get_it_and_an_unpaid_hold_has_none(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12');
        $hold = $this->holdTrip($this->guest, 'azure', '2027-05-20');

        $this->get("/account/trips/{$trip->ulid}/receipt")->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get("/account/trips/{$trip->ulid}/receipt")->assertNotFound();
        $this->actingAs($this->guest)->get("/account/trips/{$hold->ulid}/receipt")->assertNotFound();

        $this->actingAs($this->guest)->get("/admin/bookings/{$trip->reference}/receipt")->assertForbidden();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get("/admin/bookings/{$trip->reference}/receipt")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/admin/bookings/{$trip->reference}")->assertSee(route('admin.bookings.receipt', $trip->reference), false);
        $this->get("/admin/bookings/{$hold->reference}/receipt")->assertNotFound();
    }

    public function test_receipts_are_rate_limited(): void
    {
        $hold = $this->holdTrip($this->guest, 'azure', '2027-05-20');
        $this->actingAs($this->guest);
        for ($i = 0; $i < 60; $i++) {
            $this->get("/account/trips/{$hold->ulid}/receipt");
        }
        $this->get("/account/trips/{$hold->ulid}/receipt")->assertTooManyRequests();
    }
}
