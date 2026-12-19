<?php

namespace Tests\Feature\Phase10;

use App\Http\Requests\Admin\LegalPageRequest;
use App\Models\AuditLog;
use App\Models\CancellationPolicy;
use App\Models\LegalPageVersion;
use App\Models\User;
use App\Services\LegalPageService;
use App\Support\LegalMarkdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * Phase 10.C.5 — the Terms, Privacy and Cancellation policy pages are edited in Admin → Website → Legal pages: the
 * designed draft shows until the first save, the text is safe Markdown (no HTML, no unsafe links, no outside
 * pictures), placeholders fill in the business details and the live policies, every save is a kept version (the
 * draft first), "Last updated" moves only when asked, a save never replaces a newer one unseen, Preview saves nothing,
 * and only admins get in.
 */
class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->withTwoFactor()->create();
    }

    /** The edit form as the admin screen sends it. @param  array<string, mixed>  $changes  @return array<string, mixed> */
    private function form(string $page = 'terms', array $changes = []): array
    {
        $current = app(LegalPageService::class)->current($page);

        return array_replace(['heading' => $current['heading'], 'intro' => $current['intro'], 'body' => $current['body'], 'new_date' => '1', 'base' => $current['version']], $changes);
    }

    public function test_the_draft_shows_until_saved_with_the_business_details_and_the_live_policies(): void
    {
        CancellationPolicy::factory()->flexible()->create(['sort' => 1]);
        CancellationPolicy::factory()->create(['sort' => 2, 'points' => ['Half back *between* 3 and 5 days.']]);
        CancellationPolicy::factory()->create(['slug' => 'old', 'name' => 'Retired', 'is_active' => false]);
        $email = (string) site('email');

        $this->get('/terms')->assertOk()
            ->assertSee('Terms of <em>Service</em>', false)
            ->assertSee('Last updated November 21, 2026')
            ->assertSee('<h2 id="bookings-and-payment">Bookings and payment</h2>', false)
            ->assertSee('href="#bookings-and-payment"', false)
            ->assertSee('href="mailto:'.$email.'"', false)
            ->assertDontSee('{business}')
            ->assertDontSee('{contact}');

        $this->get('/privacy')->assertOk()->assertSee('Who we share it with')->assertSee('href="mailto:'.$email.'"', false);

        $this->get('/cancellation-policy')->assertOk()
            ->assertSee('<h2 id="weather">Weather and safety</h2>', false) // the footer's "Weather Policy" link
            ->assertSee('class="legal-table"', false)
            ->assertSee('24 hours or more before the start')
            ->assertSee('50% from 3 to 5 days before')
            ->assertSee('Less than 3 days before')
            ->assertSee('Half back *between* 3 and 5 days.') // the policy's own words, not formatting
            ->assertDontSee('Retired')
            ->assertDontSee('{policies}');
    }

    public function test_the_text_is_rendered_safely(): void
    {
        $markdown = "# Big title\n\n<script>alert(1)</script>\n\n[click](javascript:alert(1)) and [ours](/terms) and [theirs](https://example.org/x)\n\n"
            ."![tracker](https://evil.test/pixel.png)\n\n## Same\n\n## Same\n\n## Weather and safety {#weather}\n\n### Small\n\n{unknown} {email}";
        $out = LegalMarkdown::render($markdown, ['email' => '[a@b.test](<mailto:a@b.test>)']);
        $html = (string) $out['html'];

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('tracker', $html);
        $this->assertStringNotContainsString('<h1', $html);
        $this->assertStringContainsString('<h2 id="big-title">Big title</h2>', $html);
        $this->assertStringContainsString('<a href="/terms">ours</a>', $html);
        $this->assertStringContainsString('<a rel="nofollow noopener noreferrer" target="_blank" href="https://example.org/x">theirs</a>', $html);
        $this->assertStringContainsString('<a>click</a>', $html, 'an unsafe link loses its address');
        $this->assertStringContainsString('<h3 id="small">Small</h3>', $html);
        $this->assertStringContainsString('{unknown}', $html);
        $this->assertStringContainsString('href="mailto:a@b.test"', $html);
        $this->assertSame(['big-title' => 'Big title', 'same' => 'Same', 'same-2' => 'Same', 'weather' => 'Weather and safety'], $out['toc']);

        $this->assertSame('Tom \\& Co\\. \\*VIP\\* \\[x\\]\\(y\\)', LegalMarkdown::escape("Tom & Co. *VIP*\n[x](y)"));
    }

    public function test_only_admins_edit_the_legal_pages(): void
    {
        $this->get('/admin/website/legal/terms')->assertRedirect('/login');
        $this->put('/admin/website/legal/terms', $this->form())->assertRedirect('/login');

        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/admin/website/legal/terms')->assertForbidden();
        $this->actingAs($customer)->put('/admin/website/legal/terms', $this->form(changes: ['body' => 'Hacked by a customer, who should never get here.']))->assertForbidden();
        $this->actingAs($customer)->put('/admin/website/legal/terms/preview', $this->form())->assertForbidden();
        $this->assertSame(0, LegalPageVersion::query()->count());

        $this->actingAs($this->admin)->get('/admin/website/legal')->assertRedirect('/admin/website/legal/terms');
        $this->get('/admin/website/legal/terms')->assertOk()->assertSee('## Bookings and payment')->assertSee('{policies}')->assertSee('data-counter', false)->assertSee('Not saved here yet');
        $this->get('/admin/website/legal/cookies')->assertNotFound();
        $this->get('/admin/website/legal/terms?from='.strtolower((string) str()->ulid()))->assertNotFound();
    }

    public function test_a_save_is_a_new_version_on_the_website_and_logged(): void
    {
        $this->travelTo(now('America/Chicago')->setDate(2026, 12, 18)->setTime(10, 0));
        $body = "## About us\n\nWe sail **{business}** boats.\n\n## A new section\n\nNew words here for the guests to read.";

        $this->actingAs($this->admin)->put('/admin/website/legal/terms', $this->form(changes: ['heading' => 'Our *Terms*', 'body' => str_replace("\n", "\r\n", $body)."\r\n"]))
            ->assertRedirect('/admin/website/legal/terms')->assertSessionHas('status', 'Terms of Service saved — it shows on the website now.');

        $versions = LegalPageVersion::query()->where('page', 'terms')->orderBy('id')->get();
        $this->assertCount(2, $versions, 'the first save keeps the designed draft as the first version');
        $this->assertNull($versions[0]->user_id);
        $this->assertSame('2026-11-21', $versions[0]->updated_on->toDateString());
        $this->assertSame($body, $versions[1]->body, 'stored with \n line ends and no trailing newline');
        $this->assertSame('2026-12-18', $versions[1]->updated_on->toDateString());
        $this->assertSame($this->admin->id, $versions[1]->user_id);

        $log = AuditLog::query()->where('action', 'legal_page.updated')->sole();
        $this->assertSame(['page' => 'terms', 'heading' => 'Terms of *Service*', 'text' => number_format(mb_strlen($versions[0]->body)).' characters', 'last_updated' => '2026-11-21'], $log->before);
        $this->assertSame('Our *Terms*', $log->after['heading']);

        $this->get('/terms')->assertOk()->assertSee('Our <em>Terms</em>', false)->assertSee('A new section')
            ->assertSee('<strong>'.e((string) site('name')).'</strong>', false)->assertSee('Last updated December 18, 2026')->assertDontSee('Bookings and payment');
        $this->get('/admin/website/legal/terms')->assertSee('On the website')->assertSee('The first draft');

        // The same text again: nothing saved. A typo fix with the date kept: a new version, same "Last updated".
        $this->put('/admin/website/legal/terms', $this->form())->assertSessionHas('status', 'Nothing changed.');
        $this->assertSame(2, LegalPageVersion::query()->count());
        $this->travel(3)->days();
        $this->put('/admin/website/legal/terms', $this->form(changes: ['body' => $body.' Fixed.', 'new_date' => '0']));
        $this->assertSame('2026-12-18', LegalPageVersion::query()->latest('id')->first()->updated_on->toDateString());
        $this->get('/terms')->assertSee('Last updated December 18, 2026')->assertSee('Fixed.');
    }

    public function test_a_save_never_replaces_a_newer_version_unseen(): void
    {
        $this->actingAs($this->admin)->put('/admin/website/legal/privacy', $this->form('privacy', ['body' => "## Mine\n\nThe first admin saved this text."]));
        $stale = $this->form('privacy', ['body' => "## Theirs\n\nA second admin opened the page earlier.", 'base' => null]);

        $this->put('/admin/website/legal/privacy', $stale)->assertSessionHasErrors('body');
        $this->assertSame(2, LegalPageVersion::query()->count());
        $this->get('/privacy')->assertSee('The first admin saved this text.');

        // Reopened (the form carries the newest version): the save goes through.
        $this->put('/admin/website/legal/privacy', $this->form('privacy', ['body' => $stale['body']]))->assertSessionHasNoErrors();
        $this->get('/privacy')->assertSee('A second admin opened the page earlier.');
    }

    public function test_invalid_text_is_refused(): void
    {
        $this->actingAs($this->admin);
        $this->put('/admin/website/legal/terms', $this->form(changes: ['body' => "## Hi\n\n<a href=\"https://evil.test\">click</a> <script>x</script>"]))->assertSessionHasErrors('body');
        $this->put('/admin/website/legal/terms', $this->form(changes: ['heading' => 'Terms of *Service']))->assertSessionHasErrors('heading');
        $this->put('/admin/website/legal/terms', $this->form(changes: ['heading' => str_repeat('a', LegalPageRequest::HEADING_MAX + 1)]))->assertSessionHasErrors('heading');
        $this->put('/admin/website/legal/terms', $this->form(changes: ['intro' => '<b>bold</b>']))->assertSessionHasErrors('intro');
        $this->put('/admin/website/legal/terms', $this->form(changes: ['body' => '']))->assertSessionHasErrors('body');
        $this->put('/admin/website/legal/terms', $this->form(changes: ['body' => str_repeat('a', LegalPageRequest::BODY_MAX + 1)]))->assertSessionHasErrors('body');
        $this->put('/admin/website/legal/terms', $this->form(changes: ['base' => 'not-a-version']))->assertSessionHasErrors('base');
        $this->put('/admin/website/legal/cookies', $this->form())->assertNotFound();
        $this->assertSame(0, LegalPageVersion::query()->count());
    }

    public function test_preview_shows_the_page_without_saving(): void
    {
        $this->actingAs($this->admin)->put('/admin/website/legal/cancellation/preview', $this->form('cancellation', ['body' => "## Draft words\n\nOnly a preview of the new text."]))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('Only a preview of the new text.')
            ->assertSee('this text isn’t saved yet')
            ->assertSee('Cancellation <em>Policy</em>', false);

        $this->assertSame(0, LegalPageVersion::query()->count());
        $this->get('/cancellation-policy')->assertDontSee('Only a preview of the new text.');
        $this->put('/admin/website/legal/cancellation/preview', $this->form('cancellation', ['body' => '<b>x</b> and more words here']))->assertSessionHasErrors('body');
    }

    public function test_earlier_versions_can_be_read_and_copied_back_but_never_changed(): void
    {
        $this->actingAs($this->admin)->put('/admin/website/legal/terms', $this->form(changes: ['body' => "## Second\n\nThe second text of the terms page."]));
        $draft = LegalPageVersion::query()->where('page', 'terms')->orderBy('id')->first();

        $this->get(route('admin.website.legal.version', ['terms', $draft]))->assertOk()->assertSee('Bookings and payment')->assertSee('No — an earlier text')->assertSee('Use this text');
        $this->get(route('admin.website.legal.version', ['privacy', $draft]))->assertNotFound();
        $this->get(route('admin.website.legal.edit', ['terms', 'from' => $draft->ulid]))->assertOk()->assertSee('## Bookings and payment')->assertSee('isn’t on the website until you press Save changes');
        $this->get('/terms')->assertSee('The second text of the terms page.');

        $this->expectException(LogicException::class);
        $draft->update(['body' => 'Rewriting history.']);
    }

    public function test_saving_is_rate_limited(): void
    {
        $this->actingAs($this->admin);
        for ($i = 0; $i < 60; $i++) {
            $this->put('/admin/website/legal/terms', $this->form())->assertRedirect();
        }
        $this->put('/admin/website/legal/terms', $this->form())->assertStatus(429);
    }
}
