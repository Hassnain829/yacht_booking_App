<?php

namespace Tests\Feature\Phase9;

use App\Enums\ContactStatus;
use App\Enums\SubscriberStatus;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Notifications\ContactReplied;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 9.1–9.2 (PLAN §12) — Admin → Inbox: messages by status (spam apart) with search, a message's page (opening
 * it changes nothing), the reply emailed from the business address and kept in the thread (audit-logged), status
 * buttons, the newsletter list and its CSV; only the admin, and the dashboard count is real.
 */
class InboxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_only_the_admin_sees_the_inbox(): void
    {
        $message = ContactMessage::factory()->create();
        $this->get(route('admin.inbox.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('admin.inbox.index'))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('admin.inbox.reply', $message), ['body' => 'Hi', 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->assertSame(0, $message->replies()->count());
    }

    public function test_the_list_filters_by_status_and_search_and_spam_stays_apart(): void
    {
        ContactMessage::factory()->create(['name' => 'Priya Shah', 'message' => 'Company outing for 35 people in August']);
        ContactMessage::factory()->create(['name' => 'Tom Spammer', 'message' => 'Cheap pills for everyone', 'status' => ContactStatus::Spam]);
        ContactMessage::factory()->create(['name' => 'Lena Novak', 'message' => 'Proposal on the 4th of July?', 'status' => ContactStatus::Replied]);

        $this->actingAs($this->admin)->get(route('admin.inbox.index'))->assertOk()->assertSee('Company outing for 35 people in August')->assertDontSee('Cheap pills')->assertDontSee('Proposal on');
        $this->get(route('admin.inbox.index', ['tab' => 'all']))->assertSee('Priya Shah')->assertSee('Lena Novak')->assertDontSee('Tom Spammer');
        $this->get(route('admin.inbox.index', ['tab' => 'spam']))->assertSee('Tom Spammer');
        $this->get(route('admin.inbox.index', ['tab' => 'all', 'q' => 'july']))->assertSee('Lena Novak')->assertDontSee('Priya Shah');
        $this->get(route('admin.inbox.index', ['tab' => 'nonsense']))->assertOk()->assertSee('Priya Shah'); // not on the whitelist → the default tab
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('New messages');
    }

    public function test_the_admin_replies_by_email_and_the_thread_is_kept(): void
    {
        $message = ContactMessage::factory()->create(['name' => 'Priya Shah', 'email' => 'priya@example.com']);
        $this->actingAs($this->admin)->get(route('admin.inbox.show', $message))->assertOk()->assertSee('priya@example.com');
        $this->assertSame(ContactStatus::New, $message->refresh()->status, 'opening it changes nothing');

        $this->post(route('admin.inbox.reply', $message), ['body' => '<b>Hi</b>', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('body');
        $this->post(route('admin.inbox.reply', $message), ['body' => "Hi Priya,\n\nYes, 35 guests fit on the Odyssey.", 'idempotency_key' => (string) Str::uuid()])
            ->assertRedirect(route('admin.inbox.show', $message));

        $message->refresh();
        $this->assertSame([ContactStatus::Replied, 1], [$message->status, $message->replies()->count()]);
        $this->assertTrue(AuditLog::query()->where('action', 'contact.replied')->exists());
        Notification::assertSentOnDemand(ContactReplied::class, fn (ContactReplied $n, array $c, AnonymousNotifiable $to) => $to->routes['mail'] === ['priya@example.com' => 'Priya Shah']
            && in_array('Yes, 35 guests fit on the Odyssey\.', $n->toMail($to)->introLines, true));
        $this->get(route('admin.inbox.show', $message))->assertSee('Yes, 35 guests fit on the Odyssey.');
    }

    public function test_status_buttons_and_no_reply_to_spam(): void
    {
        $message = ContactMessage::factory()->create();
        $this->actingAs($this->admin)->post(route('admin.inbox.status', $message), ['status' => 'replied'])->assertSessionHasErrors('status'); // only open / closed / spam / new
        $this->post(route('admin.inbox.status', $message), ['status' => 'spam'])->assertRedirect(route('admin.inbox.index'));
        $this->assertSame(ContactStatus::Spam, $message->refresh()->status);
        $this->post(route('admin.inbox.reply', $message), ['body' => 'Hello there', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('body');
        Notification::assertNothingSent();
        $this->post(route('admin.inbox.status', $message), ['status' => 'open'])->assertRedirect(route('admin.inbox.show', $message));
        $this->assertSame(ContactStatus::Open, $message->refresh()->status);
    }

    public function test_the_newsletter_list_and_its_csv_hold_confirmed_subscribers_only(): void
    {
        (new NewsletterSubscriber)->forceFill(['email' => 'yes@example.com', 'status' => SubscriberStatus::Subscribed, 'confirmed_at' => now()])->save();
        (new NewsletterSubscriber)->forceFill(['email' => 'maybe@example.com', 'status' => SubscriberStatus::Pending])->save();

        $this->actingAs($this->admin)->get(route('admin.inbox.index', ['tab' => 'subscribers']))->assertOk()->assertSee('yes@example.com')->assertSee('maybe@example.com');
        $csv = $this->get(route('admin.inbox.subscribers.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('yes@example.com', $csv);
        $this->assertStringNotContainsString('maybe@example.com', $csv);
        $this->actingAs(User::factory()->owner()->create())->get(route('admin.inbox.subscribers.export'))->assertForbidden();
    }
}
