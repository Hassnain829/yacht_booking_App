<?php

namespace Tests\Feature\Phase5;

use App\Enums\PaymentIntentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 5.5 — Admin → Payments: real payments, refunds and disputes (the demo is gone), whitelisted filters and
 * sort, this month's money, and the CSV export of the filtered list (formula-looking cells kept as text). Admins
 * only.
 */
class AdminPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-05-20 10:00:00', 'America/Chicago'));
        $this->admin = User::factory()->admin()->create();
        $this->booking = Booking::factory()->create(['reference' => 'CYB-PAY222', 'contact_first_name' => '=HYPERLINK("x")', 'contact_last_name' => 'Rivera', 'contact_email' => 'jamie@example.com', 'total_cents' => 100000, 'amount_paid_cents' => 100000]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function payment(array $attributes = [], ?Booking $booking = null): Payment
    {
        return tap((new Payment)->forceFill($attributes + [
            'booking_id' => ($booking ?? $this->booking)->id, 'provider' => 'fake', 'provider_intent_id' => 'fake_pi_'.Str::lower((string) Str::ulid()),
            'amount_cents' => 100000, 'status' => PaymentIntentStatus::Succeeded, 'card_brand' => 'visa', 'card_last4' => '4242', 'paid_at' => now(), 'idempotency_key' => (string) Str::uuid(),
        ]))->save();
    }

    public function test_only_the_admin_sees_payments(): void
    {
        $this->get('/admin/payments')->assertRedirect('/login');
        $this->get('/admin/payments/export')->assertRedirect('/login');
        foreach ([User::factory()->create(), User::factory()->owner()->create()] as $user) {
            $this->actingAs($user)->get('/admin/payments')->assertForbidden();
            $this->actingAs($user)->get('/admin/payments/export')->assertForbidden();
        }
    }

    public function test_payments_show_their_state_and_filter_on_whitelists(): void
    {
        $this->payment(['fee_cents' => 3050, 'amount_refunded_cents' => 25000]);
        $other = Booking::factory()->create(['reference' => 'CYB-DCL333', 'contact_first_name' => 'Ana', 'contact_last_name' => 'Ruiz']);
        $this->payment(['status' => PaymentIntentStatus::RequiresPayment, 'failure_code' => 'card_declined', 'failure_message' => 'Your card has insufficient funds.', 'card_last4' => '9995', 'paid_at' => null, 'amount_cents' => 50000], $other);
        $this->actingAs($this->admin);

        $this->get('/admin/payments')->assertOk()->assertSee('CYB-PAY222')->assertSee('Partly refunded')->assertSee('$30.50')->assertSee('−$250.00 refunded')
            ->assertSee('CYB-DCL333')->assertSee('Declined')->assertSee('Your card has insufficient funds.')
            ->assertSee('Collected in May 2027')->assertSee('$1,000.00');
        $this->get('/admin/payments?state=declined')->assertSee('CYB-DCL333')->assertDontSee('CYB-PAY222');
        $this->get('/admin/payments?q=9995')->assertSee('CYB-DCL333')->assertDontSee('CYB-PAY222');
        $this->get('/admin/payments?q=pay222')->assertSee('CYB-PAY222')->assertDontSee('CYB-DCL333');
        $this->get('/admin/payments?state=bogus&sort=id;drop&dir=sideways&tab=nope')->assertOk()->assertSee('CYB-PAY222')->assertSee('CYB-DCL333');
        $html = $this->get('/admin/payments?sort=amount&dir=asc')->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'CYB-PAY222'), strpos($html, 'CYB-DCL333'), 'smaller amount first');
    }

    public function test_refunds_and_disputes_tabs(): void
    {
        $payment = $this->payment();
        Refund::factory()->for($this->booking)->create(['payment_id' => $payment->id, 'amount_cents' => 40000, 'status' => RefundStatus::Requested, 'policy_pct' => 100, 'fee_cents' => 2930]);
        Refund::factory()->for($this->booking)->succeeded()->create(['payment_id' => $payment->id, 'amount_cents' => 12000, 'reason' => RefundReason::Complaint, 'decided_by' => $this->admin->id]);
        (new Dispute)->forceFill(['booking_id' => $this->booking->id, 'payment_id' => $payment->id, 'provider' => 'stripe', 'provider_dispute_id' => 'dp_1', 'amount_cents' => 100000, 'reason' => 'fraudulent', 'status' => 'needs_response'])->save();
        $this->actingAs($this->admin);

        $this->get('/admin/payments')->assertSee('1 to approve')->assertSee('1 open');
        $this->get('/admin/payments?tab=refunds')->assertOk()->assertSee('Awaiting approval')->assertSee('$400.00')->assertSee('Policy 100%')->assertSee('A complaint')->assertSee($this->admin->name);
        $this->get('/admin/payments?tab=refunds&status=succeeded')->assertSee('$120.00')->assertDontSee('$400.00');
        $this->get('/admin/payments?tab=disputes')->assertOk()->assertSee('Fraudulent')->assertSee('Needs response');
        $this->get('/admin/payments?tab=disputes&state=closed')->assertDontSee('Needs response');
        $this->get('/admin')->assertOk(); // the sidebar counts the open dispute
    }

    public function test_the_csv_export_is_the_filtered_list_with_formulas_defused(): void
    {
        $this->payment(['fee_cents' => 3050]);
        $this->actingAs($this->admin);

        $response = $this->get('/admin/payments/export?state=paid')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8');
        $this->assertStringContainsString('payments-2027-05-20.csv', (string) $response->headers->get('Content-Disposition'));
        $rows = array_map('str_getcsv', array_filter(explode("\n", $response->streamedContent())));
        $this->assertSame(['Date (Chicago)', 'Booking', 'Guest', 'Email', 'Provider', 'Card', 'Status', 'Failure', 'Amount', 'Card fee', 'Refunded'], $rows[0]);
        $this->assertSame(['CYB-PAY222', '\'=HYPERLINK("x") Rivera', 'jamie@example.com', 'Paid', '1000.00', '30.50'], [$rows[1][1], $rows[1][2], $rows[1][3], $rows[1][6], $rows[1][8], $rows[1][9]]);
        $this->assertCount(1, $this->get('/admin/payments/export?state=declined')->streamedContent() === '' ? [] : array_filter(explode("\n", $this->get('/admin/payments/export?state=declined')->streamedContent())), 'only the header');

        $refunds = array_map('str_getcsv', array_filter(explode("\n", $this->get('/admin/payments/export?tab=refunds')->streamedContent())));
        $this->assertSame('Created (Chicago)', $refunds[0][0]);
    }

    public function test_the_export_is_rate_limited(): void
    {
        $this->actingAs($this->admin);
        for ($i = 0; $i < 60; $i++) {
            $this->get('/admin/payments/export?tab=disputes');
        }
        $this->get('/admin/payments/export?tab=disputes')->assertTooManyRequests();
    }
}
