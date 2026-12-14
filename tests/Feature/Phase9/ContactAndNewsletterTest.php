<?php

namespace Tests\Feature\Phase9;

use App\Enums\ContactStatus;
use App\Enums\SubscriberStatus;
use App\Models\ContactMessage;
use App\Models\Experience;
use App\Models\NewsletterSubscriber;
use App\Notifications\ContactAutoReply;
use App\Notifications\ContactMessageReceived;
use App\Notifications\NewsletterConfirm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Phase 9.1 + 9.2 (PLAN §8.2, D32) — the contact form (stored, the business emailed with Reply-To, an auto-reply;
 * a bot stored as spam and told "sent"; strict validation; rate limits) and the newsletter (double opt-in, the same
 * answer for every address, no email flooding, signed links that open a page and post to change anything), with
 * Cloudflare Turnstile checked on the server when its keys are set (and the CSP allowing it only then).
 */
class ContactAndNewsletterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** @param  array<string, mixed>  $overrides */
    private function contact(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Jane Smith',
            'email' => 'Jane@Example.com',
            'phone' => '(312) 555-0100',
            'date' => now()->addMonth()->toDateString(),
            'guests' => '7-13',
            'experience' => null,
            'message' => "Birthday trip for 10 friends.\nCan we bring a cake?",
            'website' => '',
        ];
    }

    private function turnstileOn(): void
    {
        config(['services.turnstile.site_key' => '1x00000000000000000000AA', 'services.turnstile.secret_key' => 'secret-key']);
    }

    public function test_a_message_is_stored_the_team_emailed_and_the_sender_answered(): void
    {
        $experience = Experience::factory()->create(['slug' => 'sunset', 'name' => 'Sunset Skyline Cruise']);
        $this->postJson(route('contact.store'), $this->contact(['experience' => 'sunset', 'message' => 'Is [this](https://evil.example) **bold**? <3 we love boats!']))->assertNoContent();

        $message = ContactMessage::query()->sole();
        $this->assertSame([ContactStatus::New, 'jane@example.com', $experience->id, '7-13'], [$message->status, $message->email, $message->experience_id, $message->guests_range]);
        Notification::assertSentOnDemand(ContactMessageReceived::class, function (ContactMessageReceived $n, array $c, AnonymousNotifiable $to) {
            $mail = $n->toMail($to);
            $body = implode("\n", $mail->introLines);

            return $to->routes['mail'] === 'hello@chicagoyachtbooking.com' && $mail->replyTo === [['jane@example.com', 'Jane Smith']]
                && str_contains($body, '\[this\]\(https://evil\.example\)') && str_contains($body, 'Sunset Skyline Cruise');
        });
        Notification::assertSentOnDemand(ContactAutoReply::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === ['jane@example.com' => 'Jane Smith']);
    }

    public function test_a_bot_is_kept_as_spam_and_hears_the_same_answer(): void
    {
        $this->postJson(route('contact.store'), $this->contact(['website' => 'http://spam.example']))->assertNoContent();

        $this->assertSame(ContactStatus::Spam, ContactMessage::query()->sole()->status);
        Notification::assertNothingSent();
    }

    public function test_the_contact_form_is_validated_strictly(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        Experience::factory()->create(['slug' => 'hidden', 'is_active' => false]);
        foreach ([
            ['name' => ''], ['email' => 'not-an-email'], ['message' => 'short'], ['message' => 'Hello <script>alert(1)</script> there'],
            ['date' => now()->subDay()->toDateString()], ['guests' => '1000'], ['experience' => 'hidden'], ['phone' => 'call me'],
            ['name' => "Jane\r\nBcc: x@example.com"], ['message' => str_repeat('a', 2001)],
        ] as $bad) {
            $this->postJson(route('contact.store'), $this->contact($bad))->assertStatus(422)->assertJsonValidationErrors(array_key_first($bad));
        }
        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_the_contact_form_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('contact.store'), $this->contact(['email' => "jane{$i}@example.com"]))->assertNoContent();
        }
        $this->postJson(route('contact.store'), $this->contact(['email' => 'jane9@example.com']))->assertStatus(429);
    }

    public function test_turnstile_is_checked_on_the_server_when_its_keys_are_set(): void
    {
        $this->get(route('contact'))->assertOk()->assertDontSee('cf-turnstile', false);
        $this->assertStringNotContainsString('challenges.cloudflare.com', (string) $this->get(route('contact'))->headers->get('Content-Security-Policy'));

        $this->turnstileOn();
        $page = $this->get(route('contact'))->assertOk()->assertSee('class="cf-turnstile mt-6" data-sitekey="1x00000000000000000000AA"', false);
        $this->assertStringContainsString('https://challenges.cloudflare.com', (string) $page->headers->get('Content-Security-Policy'));

        // Cloudflare says no, then can't be reached (fails closed), then says yes.
        Http::fakeSequence('challenges.cloudflare.com/*')->push(['success' => false])->pushFailedConnection()->push(['success' => true]);
        $this->postJson(route('contact.store'), $this->contact())->assertStatus(422)->assertJsonValidationErrors('turnstile'); // no token: not even asked
        $this->postJson(route('contact.store'), $this->contact(['cf-turnstile-response' => 'bad-token']))->assertStatus(422)->assertJsonValidationErrors('turnstile');
        $this->postJson(route('contact.store'), $this->contact(['cf-turnstile-response' => 'any']))->assertStatus(422)->assertJsonValidationErrors('turnstile');
        $this->assertSame(0, ContactMessage::query()->count());

        $this->postJson(route('contact.store'), $this->contact(['cf-turnstile-response' => 'good-token']))->assertNoContent();
        Http::assertSent(fn ($request) => $request['secret'] === 'secret-key' && $request['response'] === 'good-token');

        // Sign-up and the captain application ask for it too.
        $this->post('/register', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'new@example.com', 'password' => 'Harbor-Sunset-2026', 'password_confirmation' => 'Harbor-Sunset-2026', 'terms' => '1'])
            ->assertSessionHasErrors('turnstile');
    }

    public function test_newsletter_double_opt_in_with_one_answer_for_every_address(): void
    {
        $this->postJson(route('newsletter.store'), ['email' => 'Fan@Example.com'])->assertNoContent();
        $subscriber = NewsletterSubscriber::query()->sole();
        $this->assertSame([SubscriberStatus::Pending, 'fan@example.com'], [$subscriber->status, $subscriber->email]);
        Notification::assertSentOnDemandTimes(NewsletterConfirm::class, 1);

        // Asking again at once: same answer, no second email (nobody can flood an inbox through the form).
        $this->postJson(route('newsletter.store'), ['email' => 'fan@example.com'])->assertNoContent();
        Notification::assertSentOnDemandTimes(NewsletterConfirm::class, 1);

        // The link opens a page (nothing changes); its button posts to the same signed URL.
        $link = URL::temporarySignedRoute('newsletter.confirm', now()->addDays(7), ['subscriber' => $subscriber->ulid]);
        $this->get($link)->assertOk()->assertSee('Confirm your subscription')->assertSee('fan@example.com');
        $this->assertSame(SubscriberStatus::Pending, $subscriber->refresh()->status);
        $this->post($link)->assertOk()->assertSee('You&#039;re subscribed', false);
        $this->assertSame(SubscriberStatus::Subscribed, $subscriber->refresh()->status);

        // Already on the list: the same answer, and no email.
        $this->travel(11)->minutes();
        $this->postJson(route('newsletter.store'), ['email' => 'fan@example.com'])->assertNoContent();
        Notification::assertSentOnDemandTimes(NewsletterConfirm::class, 1);

        // A tampered or unsigned link is refused; unsubscribing works the same way.
        $this->post(route('newsletter.confirm.store', $subscriber))->assertForbidden();
        $this->get($link.'x')->assertForbidden();
        $out = URL::signedRoute('newsletter.unsubscribe', ['subscriber' => $subscriber->ulid]);
        $this->get($out)->assertOk()->assertSee('Unsubscribe');
        $this->post($out)->assertOk()->assertSee('You&#039;re unsubscribed', false);
        $this->assertSame(SubscriberStatus::Unsubscribed, $subscriber->refresh()->status);
    }

    public function test_the_newsletter_form_rejects_bad_input_bots_and_floods(): void
    {
        $this->postJson(route('newsletter.store'), ['email' => 'nope'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson(route('newsletter.store'), ['email' => 'bot@example.com', 'website' => 'x'])->assertNoContent();
        $this->assertSame(0, NewsletterSubscriber::query()->count());
        for ($i = 0; $i < 3; $i++) {
            $this->postJson(route('newsletter.store'), ['email' => "fan{$i}@example.com"])->assertNoContent();
        }
        $this->postJson(route('newsletter.store'), ['email' => 'fan9@example.com'])->assertStatus(429);
    }
}
