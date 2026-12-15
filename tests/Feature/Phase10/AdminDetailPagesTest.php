<?php

namespace Tests\Feature\Phase10;

use App\Enums\CaptainSource;
use App\Enums\ContactStatus;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\OwnerProfile;
use App\Models\Refund;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\WithdrawalService;
use App\Support\Admin\BookingNextStep;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 10.B.6 — the admin's detail pages say what to do next: a booking (BookingNextStep + the trip's progress), an
 * inbox message (a conversation with the reply form guarded against leaving), and a withdrawal request (what to check
 * before approving). Read only: the pages' own forms still do the work.
 */
class AdminDetailPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-05-14 10:00:00', 'America/Chicago'));
        $this->admin = User::factory()->admin()->create();
    }

    public function test_a_booking_says_its_next_step_most_urgent_first(): void
    {
        $booking = Booking::factory()->create(['captain_source' => CaptainSource::Platform, 'amount_paid_cents' => 100000]);
        $booking->load(['refunds', 'disputes', 'captainOffers']);

        $step = BookingNextStep::for($booking, true, true, 100000);
        $this->assertSame(['warning', 'This trip needs a captain', '#captain'], [$step['tone'], $step['title'], $step['href']]);
        $this->assertSame(['done', 'done', 'current', 'todo', 'todo'], array_column(BookingNextStep::progress($booking), 'state'));

        Refund::factory()->for($booking)->create(['amount_cents' => 40000, 'status' => RefundStatus::Requested, 'policy_pct' => 100]);
        $step = BookingNextStep::for($booking->load('refunds'), true, true, 100000);
        $this->assertSame(['The guest asked for a refund', '#refunds'], [$step['title'], $step['href']], 'money comes before the captain');
        $this->assertStringContainsString('$400.00', $step['text']);
        $this->assertSame('This trip needs a captain', BookingNextStep::for($booking, true, false, 100000)['title'], 'only someone who may refund is sent to the refund');

        $hold = Booking::factory()->hold()->create()->load(['refunds', 'disputes', 'captainOffers']);
        $this->assertSame(['info', 'Waiting for the guest to pay', null], array_values(array_intersect_key(BookingNextStep::for($hold, false, true, 0), array_flip(['tone', 'title', 'action']))));

        $owner = Booking::factory()->create(['captain_source' => CaptainSource::Owner, 'amount_paid_cents' => 50000])->load(['refunds', 'disputes', 'captainOffers']);
        $this->assertSame('All set', BookingNextStep::for($owner, false, true, 50000)['title']);

        $cancelled = Booking::factory()->cancelled()->create(['amount_paid_cents' => 50000, 'amount_refunded_cents' => 30000])->load(['refunds', 'disputes', 'captainOffers']);
        $this->assertSame(['Cancelled', 'stopped'], [BookingNextStep::for($cancelled, false, true, 0)['title'], BookingNextStep::progress($cancelled)[2]['state']]);

        $this->actingAs($this->admin)->get(route('admin.bookings.show', $booking->reference))->assertOk()
            ->assertSee('The guest asked for a refund')->assertSee('Trip progress')->assertSee('id="refunds"', false);
    }

    public function test_an_inbox_message_reads_as_a_conversation_with_its_next_step(): void
    {
        $message = ContactMessage::factory()->create(['name' => 'Priya Shah', 'message' => 'Company outing for 35 people']);
        $this->actingAs($this->admin);

        $this->get(route('admin.inbox.show', $message))->assertOk()
            ->assertSee('Reply to Priya')->assertSee('Conversation')->assertSee('Company outing for 35 people')
            ->assertSee('data-guard', false)->assertSee('data-counter', false);

        $this->post(route('admin.inbox.reply', $message), ['body' => 'Hi Priya, happy to help with your outing.', 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame(ContactStatus::Replied, $message->fresh()->status);
        $this->get(route('admin.inbox.show', $message))->assertOk()->assertSee('Replied')->assertSee('Hi Priya, happy to help with your outing.')->assertDontSee('Reply to Priya');

        $this->get(route('admin.inbox.index', ['tab' => 'new']))->assertOk()->assertSee('You’re all caught up', false);
        $this->get(route('admin.inbox.index', ['tab' => 'all', 'q' => 'nothing-like-this']))->assertOk()->assertSee('Clear filters');
    }

    public function test_a_withdrawal_request_lists_what_to_check_before_approving(): void
    {
        $owner = User::factory()->owner()->withTwoFactor()->create(['first_name' => 'Marcus', 'last_name' => 'Reed']);
        $profile = OwnerProfile::factory()->connected()->create(['user_id' => $owner->id, 'stripe_account_id' => 'acct_test_marcus']);
        app(LedgerService::class)->adjust($owner, 120000, 'Opening balance', $this->admin, (string) Str::uuid());
        app(WithdrawalService::class)->request($owner, 50000, (string) Str::uuid());
        $this->actingAs($this->admin);

        $this->get('/admin/payouts')->assertOk()
            ->assertSee('Payout account active')->assertSee('Payouts not paused')->assertSee('available balance $700.00')
            ->assertSee('No open complaints')->assertSee('Ready to approve.')->assertSee('How this works');

        $profile->forceFill(['payouts_paused' => true])->save();
        $this->get('/admin/payouts')->assertOk()->assertSee('Payouts paused — resume them first')->assertSee('Can’t be approved yet', false);
    }
}
