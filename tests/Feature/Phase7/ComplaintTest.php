<?php

namespace Tests\Feature\Phase7;

use App\Enums\BoatOwnership;
use App\Enums\BookingStatus;
use App\Enums\ComplaintResolution;
use App\Enums\ComplaintStatus;
use App\Enums\LedgerEntryStatus;
use App\Enums\LedgerEntryType;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\Booking;
use App\Models\BookingComplaint;
use App\Models\LedgerEntry;
use App\Models\Media;
use App\Models\OwnerProfile;
use App\Models\User;
use App\Notifications\ComplaintOpened;
use App\Notifications\ComplaintReceived;
use App\Notifications\ComplaintResolved;
use App\Notifications\NewComplaint;
use App\Notifications\RefundSent;
use App\Services\LedgerService;
use App\Services\PublicCatalog;
use App\Support\StartTimes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesBookings;
use Tests\Concerns\SeedsPublicCatalog;
use Tests\TestCase;

/**
 * Phase 7.4 — a guest reports a problem after the trip (within the window, once, photos kept private); the trip's
 * owner earnings go on hold; the owner answers once (never seeing the guest's contact details); the admin decides
 * (no action, a deduction up to the trip's earnings, a refund, both, or reject — a reason + the password, audited)
 * and the earnings are released with any deduction. §8.2 set for each endpoint: guest, wrong user (404), wrong
 * role, invalid input (422), valid, duplicate request, rate limit (429).
 */
class ComplaintTest extends TestCase
{
    use MakesBookings, RefreshDatabase, SeedsPublicCatalog;

    private User $owner;

    private User $guest;

    private User $admin;

    private Boat $boat;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2027-05-03 10:00:00', 'America/Chicago'));
        $this->seedPublicCatalog();
        $this->owner = User::factory()->owner()->create(['first_name' => 'Marcus']);
        OwnerProfile::factory()->create(['user_id' => $this->owner->id, 'commission_bp' => 1500]);
        $this->boat = Boat::query()->where('slug', 'azure')->sole();
        $this->boat->forceFill(['ownership' => BoatOwnership::Owner, 'owner_id' => $this->owner->id, 'allow_multiple_bookings' => true])->save();
        foreach (range(0, 6) as $day) {
            $this->boat->availabilityRules()->create(['weekday' => $day, 'is_open' => true, 'start_times' => StartTimes::defaults()]);
        }
        PublicCatalog::flush();
        $this->guest = User::factory()->create(['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com', 'phone' => '+13125550147']);
        $this->admin = User::factory()->admin()->create();
    }

    private function at(string $chicago): void
    {
        $this->travelTo(CarbonImmutable::parse($chicago, 'America/Chicago'));
    }

    /** A paid trip on May 12 (12:00–15:00 Chicago), now just over. */
    private function ranTrip(): Booking
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12');
        $this->at('2027-05-12 18:00');

        return $trip;
    }

    /** @param  array<string, mixed>  $fields */
    private function report(Booking $trip, array $fields = [], ?User $as = null, ?string $key = null): TestResponse
    {
        return $this->actingAs($as ?? $this->guest)->post(route('account.trips.complaint', $trip), $fields + [
            'category' => 'cleanliness',
            'description' => 'The cabin was dirty and the cooler did not work at all.',
        ], ['Accept' => 'application/json', 'Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function reported(?Booking $trip = null): BookingComplaint
    {
        $this->report($trip ?? $this->ranTrip())->assertCreated();

        return BookingComplaint::query()->latest('id')->firstOrFail();
    }

    /** @param  array<string, mixed>  $fields */
    private function resolve(BookingComplaint $complaint, array $fields, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->post(route('admin.complaints.resolve', $complaint), $fields + [
            'note' => 'We checked the photos and spoke with the captain.',
            'reason' => 'Reviewed both sides of the report.',
            'password' => 'password',
            'dialog' => 'resolve-'.$complaint->ulid,
        ]);
    }

    /** @return list<string> */
    private function statuses(Booking $trip): array
    {
        return LedgerEntry::query()->where('booking_id', $trip->id)->whereIn('type', LedgerEntryType::tripTypes())->get()
            ->map(fn (LedgerEntry $entry) => $entry->status->value)->unique()->values()->all();
    }

    public function test_a_guest_reports_a_problem_with_photos_and_the_owners_earnings_go_on_hold(): void
    {
        $trip = $this->ranTrip();
        $net = app(LedgerService::class)->balances($this->owner)['pending'];
        Notification::fake();

        $this->report($trip, ['photos' => [UploadedFile::fake()->image('cabin.jpg', 900, 600), UploadedFile::fake()->image('cooler.png', 400, 300)]])
            ->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.category_label', 'Cleanliness')
            ->assertJsonMissingPath('data.description');

        $complaint = BookingComplaint::query()->sole();
        $this->assertSame([$trip->id, $this->guest->id, $this->owner->id, ComplaintStatus::Open], [$complaint->booking_id, $complaint->customer_id, $complaint->owner_id, $complaint->status]);
        $this->assertCount(2, $complaint->held_entries);
        $this->assertSame(['on_hold'], $this->statuses($trip));
        $balances = app(LedgerService::class)->balances($this->owner);
        $this->assertSame([0, $net], [$balances['pending'], $balances['on_hold']]);

        $photos = $complaint->photos()->get();
        $this->assertCount(2, $photos);
        foreach ($photos as $photo) {
            $this->assertSame(['local', 'image/webp', $this->guest->id], [$photo->disk, $photo->mime, $photo->uploaded_by]);
            Storage::disk('local')->assertExists($photo->path);
        }

        Notification::assertSentTo($this->owner, ComplaintOpened::class);
        Notification::assertSentTo(new AnonymousNotifiable, NewComplaint::class);
        Notification::assertSentTo(new AnonymousNotifiable, ComplaintReceived::class);
        $this->assertTrue(AuditLog::query()->where('action', 'complaint.opened')->exists());

        // While it is open, the 72-hour release leaves the trip alone.
        $this->at('2027-05-20 10:00');
        app(LedgerService::class)->release();
        $this->assertSame(['on_hold'], $this->statuses($trip));

        // The trip page shows the report instead of the form.
        $this->actingAs($this->guest)->get(route('account.trips.show', $trip))->assertOk()->assertSee('Your report')->assertSee('Our team is looking into it')->assertDontSee('id="report-form"', false);
    }

    public function test_only_the_guest_can_report_and_only_after_the_trip_within_the_window(): void
    {
        $trip = $this->paidTrip($this->guest, 'azure', '2027-05-12');
        $cancelled = $this->paidTrip($this->guest, 'azure', '2027-05-11');
        $cancelled->forceFill(['status' => BookingStatus::Cancelled])->save();

        $this->postJson(route('account.trips.complaint', $trip), [], ['Idempotency-Key' => (string) Str::uuid()])->assertUnauthorized();
        $this->at('2027-05-12 18:00');
        $this->report($trip, as: User::factory()->create())->assertNotFound();
        $this->report($trip, as: $this->owner)->assertNotFound();

        $this->at('2027-05-12 14:00'); // still on the water
        $this->report($trip)->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->at('2027-05-15 15:01'); // 72 h after the trip ended, plus a minute
        $this->report($trip)->assertUnprocessable()->assertJsonValidationErrors('report');

        $this->report($cancelled)->assertUnprocessable()->assertJsonValidationErrors('report');

        $this->at('2027-05-15 14:59');
        $this->report($trip)->assertCreated();
    }

    public function test_one_report_per_trip_and_the_same_request_twice_is_answered_once(): void
    {
        $trip = $this->ranTrip();
        $key = (string) Str::uuid();

        $this->report($trip, key: $key)->assertCreated();
        $this->report($trip, key: $key)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->report($trip)->assertUnprocessable()->assertJsonPath('errors.report.0', 'You already reported a problem with this trip. Our team is looking into it.');
        $this->assertSame(1, BookingComplaint::query()->count());
    }

    public function test_invalid_reports_are_refused(): void
    {
        $trip = $this->ranTrip();
        $cases = [
            'category' => ['category' => ''],
            'category ' => ['category' => 'refund_please'],
            'description' => ['description' => 'Too short'],
            'description ' => ['description' => '<script>alert(1)</script> The boat was dirty, really dirty.'],
            'description  ' => ['description' => str_repeat('a', 2001)],
            'photos' => ['photos' => array_map(fn (int $i) => UploadedFile::fake()->image("p{$i}.jpg", 300, 300), range(1, 6))],
            'photos.0' => ['photos' => [UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf')]],
            'photos.0 ' => ['photos' => [UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo 1;')]],
        ];
        foreach ($cases as $field => $fields) {
            $this->travel(61)->seconds(); // each its own minute: the limit is tested below
            $this->report($trip, $fields)->assertUnprocessable()->assertJsonValidationErrors(trim($field));
        }

        $this->assertSame(0, BookingComplaint::query()->count());
        $this->assertSame(['pending'], $this->statuses($trip));
    }

    public function test_reports_are_rate_limited(): void
    {
        $trip = $this->ranTrip();
        for ($i = 0; $i < 5; $i++) {
            $this->report($trip, ['category' => ''])->assertUnprocessable();
        }
        $this->report($trip)->assertTooManyRequests();
    }

    public function test_the_owner_reads_the_report_without_the_guests_contact_and_answers_once(): void
    {
        $complaint = $this->reported();
        $this->report($complaint->booking)->assertUnprocessable(); // a second report on the same trip
        $other = User::factory()->owner()->create();

        $this->actingAs($this->owner)->get('/owner/complaints')->assertOk()
            ->assertSee('The cabin was dirty')->assertSee('Waiting for your response')->assertSee('Jamie R.')
            ->assertDontSee('jamie@example.com')->assertDontSee('5550147')->assertDontSee('Rivera');
        $this->actingAs($other)->get('/owner/complaints')->assertOk()->assertDontSee('The cabin was dirty');

        $url = route('owner.complaints.respond', $complaint);
        $this->actingAs($this->owner)->patchJson($url, ['response' => 'Short'])->assertUnprocessable()->assertJsonValidationErrors('response');
        $this->actingAs($this->owner)->patchJson($url, ['response' => '<b>Bold</b> claim about the trip'])->assertUnprocessable()->assertJsonValidationErrors('response');
        $this->actingAs($other)->patchJson($url, ['response' => 'This is not my trip at all.'])->assertNotFound();
        $this->actingAs($this->guest)->patchJson($url, ['response' => 'I am the guest, not the owner.'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->patchJson($url, ['response' => 'Not signed in at all here.'])->assertUnauthorized();

        $this->actingAs($this->owner)->patchJson($url, ['response' => 'The cabin was cleaned that morning; photos attached to our log.', 'owner_id' => $other->id])
            ->assertOk()->assertJsonPath('data.response', 'The cabin was cleaned that morning; photos attached to our log.');
        $this->actingAs($this->owner)->patchJson($url, ['response' => 'A second answer should not replace the first.'])->assertUnprocessable();
        $this->assertSame('The cabin was cleaned that morning; photos attached to our log.', $complaint->fresh()->owner_response);
        $this->actingAs($this->owner)->get('/owner/complaints')->assertSee('Under review');
        $this->actingAs($this->owner)->get('/owner')->assertOk();
    }

    public function test_report_photos_are_seen_only_by_the_team_the_guest_and_the_boats_owner(): void
    {
        $trip = $this->ranTrip();
        $this->report($trip, ['photos' => [UploadedFile::fake()->image('cabin.jpg', 900, 600)]])->assertCreated();
        $photo = Media::query()->where('model_type', 'booking_complaint')->sole();

        foreach ([$this->owner, $this->guest, $this->admin] as $reader) {
            $this->actingAs($reader)->get(route('files.show', $photo->uuid))->assertOk()->assertHeader('Content-Type', 'image/webp');
        }
        $this->actingAs(User::factory()->owner()->create())->get(route('files.show', $photo->uuid))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('files.show', $photo->uuid))->assertNotFound();
    }

    public function test_owner_responses_are_rate_limited(): void
    {
        $complaint = $this->reported();
        $this->actingAs($this->owner);
        for ($i = 0; $i < 10; $i++) {
            $this->patchJson(route('owner.complaints.respond', $complaint), ['response' => 'x'])->assertUnprocessable();
        }
        $this->patchJson(route('owner.complaints.respond', $complaint), ['response' => 'x'])->assertTooManyRequests();
    }

    public function test_no_action_releases_the_earnings_on_their_usual_schedule(): void
    {
        $complaint = $this->reported();
        $trip = $complaint->booking;
        Notification::fake();

        $this->resolve($complaint, ['outcome' => 'no_action'])->assertRedirect()->assertSessionHasNoErrors();
        $complaint->refresh();
        $this->assertSame([ComplaintStatus::Resolved, ComplaintResolution::NoAction, 0, $this->admin->id], [$complaint->status, $complaint->resolution, $complaint->deduction_cents, $complaint->resolved_by]);
        $this->assertSame(['pending'], $this->statuses($trip)); // its 72 hours aren't over yet
        Notification::assertSentTo($this->owner, ComplaintResolved::class, fn (ComplaintResolved $mail) => $mail->forOwner);
        Notification::assertSentTo(new AnonymousNotifiable, ComplaintResolved::class, fn (ComplaintResolved $mail) => ! $mail->forOwner);
        $this->assertTrue(AuditLog::query()->where('action', 'complaint.resolved')->exists());

        $this->at('2027-05-15 15:00');
        app(LedgerService::class)->release();
        $this->assertSame(['available'], $this->statuses($trip));
        $this->actingAs($this->guest)->get(route('account.trips.show', $trip))->assertSee('We checked the photos and spoke with the captain.');
    }

    public function test_a_deduction_is_capped_at_the_trips_earnings_and_released_with_them(): void
    {
        $complaint = $this->reported();
        $trip = $complaint->booking;
        $net = app(LedgerService::class)->deductibleCents($trip);
        $this->at('2027-05-16 10:00'); // after the 72 hours: the trip is released at once

        $this->resolve($complaint, ['outcome' => 'deduction', 'deduction' => number_format(($net + 1) / 100, 2, '.', '')])
            ->assertSessionHasErrors('deduction', null, 'sensitive');
        $this->assertTrue($complaint->fresh()->isOpen());

        $this->resolve($complaint, ['outcome' => 'deduction', 'deduction' => '100.00', 'amount' => '999'])->assertSessionHasNoErrors();
        $deduction = LedgerEntry::query()->where('type', LedgerEntryType::Deduction)->sole();
        $this->assertSame([-10000, $complaint->id, $this->owner->id, $this->admin->id, LedgerEntryStatus::Available], [$deduction->amount_cents, $deduction->complaint_id, $deduction->account_id, $deduction->created_by, $deduction->status]);
        $this->assertSame(10000, $complaint->fresh()->deduction_cents);
        $this->assertNull($complaint->fresh()->refund_id); // the refund amount was ignored: not this outcome
        $this->assertSame($net - 10000, app(LedgerService::class)->balances($this->owner)['available']);
    }

    public function test_a_refund_goes_to_the_guest_and_leaves_the_owners_earnings(): void
    {
        $complaint = $this->reported();
        $trip = $complaint->booking;
        $net = app(LedgerService::class)->deductibleCents($trip);
        Notification::fake();

        $this->resolve($complaint, ['outcome' => 'refund', 'amount' => '50'])->assertSessionHasNoErrors();
        $complaint->refresh();
        $refund = $complaint->refund;
        $this->assertSame([5000, RefundReason::Complaint, RefundStatus::Succeeded], [$refund->amount_cents, $refund->reason, $refund->status]);
        $this->assertSame(5000, $trip->fresh()->amount_refunded_cents);
        $this->assertSame($net, app(LedgerService::class)->deductibleCents($trip)); // a trip that ran: the owner keeps it
        Notification::assertSentTo(new AnonymousNotifiable, RefundSent::class);

        $this->at('2027-05-15 15:00');
        app(LedgerService::class)->release();
        $this->assertSame(['available'], $this->statuses($trip));
    }

    public function test_deduct_and_refund_together(): void
    {
        $complaint = $this->reported();
        $this->resolve($complaint, ['outcome' => 'deduction_and_refund', 'deduction' => '40', 'amount' => '60'])->assertSessionHasNoErrors();
        $complaint->refresh();
        $this->assertSame([ComplaintResolution::DeductionAndRefund, 4000, 6000], [$complaint->resolution, $complaint->deduction_cents, $complaint->refund->amount_cents]);
    }

    public function test_report_text_is_escaped_on_every_screen(): void
    {
        $complaint = $this->reported();
        // Written past the form (PlainText refuses HTML there), e.g. by an old import: still shown as text.
        $complaint->forceFill(['description' => '<img src=x onerror=alert(1)> dirty cabin', 'owner_response' => '<script>alert(2)</script>'])->save();

        foreach ([[$this->owner, '/owner/complaints'], [$this->admin, '/admin/complaints']] as [$user, $url]) {
            $this->actingAs($user)->get($url)->assertOk()
                ->assertDontSee('<img src=x', false)->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
                ->assertDontSee('<script>alert(2)', false);
        }
    }

    public function test_reject_and_a_house_boat_cannot_take_a_deduction(): void
    {
        $complaint = $this->reported();
        $this->resolve($complaint, ['outcome' => 'reject'])->assertSessionHasNoErrors();
        $this->assertSame([ComplaintStatus::Rejected, null, 0], [$complaint->fresh()->status, $complaint->fresh()->resolution, $complaint->fresh()->deduction_cents]);
        $this->assertSame(['pending'], $this->statuses($complaint->booking));

        $this->boat->forceFill(['ownership' => BoatOwnership::House, 'owner_id' => null])->save();
        PublicCatalog::flush();
        $this->at('2027-05-13 09:00');
        $house = $this->paidTrip($this->guest, 'azure', '2027-05-20');
        $this->at('2027-05-20 18:00');
        $houseComplaint = $this->reported($house);
        $this->assertNull($houseComplaint->owner_id);
        $this->assertNull($houseComplaint->held_entries);
        $this->resolve($houseComplaint, ['outcome' => 'deduction', 'deduction' => '10'])->assertSessionHasErrors('deduction', null, 'sensitive');
        $this->actingAs($this->admin)->get('/admin/complaints')->assertOk()->assertSee('house boat');
    }

    public function test_resolving_needs_the_admin_and_the_password_and_happens_once(): void
    {
        $complaint = $this->reported();

        $this->resolve($complaint, ['outcome' => 'no_action'], $this->owner)->assertForbidden();
        $this->resolve($complaint, ['outcome' => 'no_action'], $this->guest)->assertForbidden();
        $this->resolve($complaint, ['outcome' => 'no_action', 'password' => 'wrong-password'])->assertSessionHasErrors('password', null, 'sensitive');
        $this->resolve($complaint, ['outcome' => 'refund_everything'])->assertSessionHasErrors('outcome', null, 'sensitive');
        $this->resolve($complaint, ['outcome' => 'no_action', 'note' => '<a href=x>x</a> please'])->assertSessionHasErrors('note', null, 'sensitive');
        $this->assertTrue($complaint->fresh()->isOpen());

        $this->resolve($complaint, ['outcome' => 'no_action'])->assertSessionHasNoErrors();
        $this->resolve($complaint, ['outcome' => 'deduction', 'deduction' => '10'])->assertSessionHasErrors('action', null, 'sensitive');
        $this->assertSame(0, LedgerEntry::query()->where('type', LedgerEntryType::Deduction)->count());
        $this->post('/admin/complaints/01ARZ3NDEKTSV4RRFFQ69G5FAV/resolve', ['outcome' => 'no_action'])->assertNotFound();
    }

    public function test_resolving_is_rate_limited(): void
    {
        $complaint = $this->reported();
        $this->actingAs($this->admin);
        for ($i = 0; $i < 10; $i++) {
            $this->resolve($complaint, ['outcome' => 'bad']);
        }
        $this->resolve($complaint, ['outcome' => 'bad'])->assertTooManyRequests();
    }

    public function test_the_admin_queue_lists_open_reports_with_what_can_be_deducted_and_refunded(): void
    {
        $complaint = $this->reported();
        $this->actingAs($this->admin)->get('/admin/complaints')->assertOk()
            ->assertSee($complaint->booking->reference)->assertSee('The cabin was dirty')->assertSee('No response yet.')
            ->assertSee('Up to '.money(app(LedgerService::class)->deductibleCents($complaint->booking), 'always'), false);
        $this->actingAs($this->admin)->get('/admin/complaints?tab=closed')->assertOk()->assertSee('No closed complaints yet');
        $this->actingAs($this->admin)->get('/admin/complaints?tab=../../etc')->assertOk(); // unknown tab → the default
        $this->actingAs($this->owner)->get('/admin/complaints')->assertForbidden();
    }
}
