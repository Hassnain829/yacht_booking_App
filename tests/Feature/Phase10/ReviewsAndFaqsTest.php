<?php

namespace Tests\Feature\Phase10;

use App\Models\AuditLog;
use App\Models\Faq;
use App\Models\Review;
use App\Models\User;
use App\Services\PublicCatalog;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPublicCatalog;
use Tests\TestCase;

/**
 * Phase 10.C.2 — the website's reviews, questions and overall rating are edited in Admin → Website (they were demo
 * config): the migration carries the old content over, a save shows on the site at once (the content cache is cleared
 * by the model events), hidden ones show nowhere, deleting needs a reason and the password, and only admins get in.
 */
class ReviewsAndFaqsTest extends TestCase
{
    use RefreshDatabase, SeedsPublicCatalog;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPublicCatalog();
        $this->admin = User::factory()->admin()->withTwoFactor()->create();
    }

    public function test_the_old_content_is_carried_over_so_the_site_looks_the_same(): void
    {
        $this->assertSame([6, 9], [Review::query()->count(), Faq::query()->count()]);

        $this->get('/')->assertOk()->assertSee('Daniel R.')->assertSee('Birthday · Playpen Swim Party')
            ->assertSee('Is the captain included in the price?')->assertDontSee('Do you offer gift cards?')
            ->assertSeeInOrder(['Rated 4.9', 'from', '1,200+', 'guest reviews'], false);
        $this->get('/contact')->assertOk()->assertSee('Do you offer gift cards?')->assertDontSee('How far in advance should I book?');
        $this->get('/about')->assertOk()->assertSee('data-count="4.9"', false);
    }

    public function test_only_admins_manage_the_content(): void
    {
        $review = Review::query()->firstOrFail();
        $this->get('/admin/reviews')->assertRedirect('/login');
        $this->put(route('admin.reviews.rating'), ['rating' => '1'])->assertRedirect('/login');

        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/admin/reviews')->assertForbidden();
        $this->actingAs($customer)->get('/admin/faqs')->assertForbidden();
        $this->actingAs($customer)->put(route('admin.reviews.update', $review), ['name' => 'Hacker', 'rating' => 1, 'quote' => 'Changed by someone who should not.', 'is_active' => 1, 'sort' => 0])->assertForbidden();
        $this->actingAs($customer)->put(route('admin.reviews.rating'), ['rating' => '1.0'])->assertForbidden();
        $this->assertSame('Daniel R.', Review::query()->orderBy('sort')->value('name'));

        $this->actingAs($this->admin)->get('/admin/reviews/'.strtolower((string) str()->ulid()).'/edit')->assertNotFound();
    }

    public function test_a_new_review_shows_on_the_home_page_and_a_hidden_one_does_not(): void
    {
        $this->get('/')->assertOk(); // the content is cached now…
        $this->actingAs($this->admin)->post(route('admin.reviews.store'), [
            'name' => 'Priya S.', 'trip' => 'Anniversary · Sunset Sail', 'rating' => 5, 'quote' => 'The calmest, loveliest evening — the captain timed the sunset perfectly.', 'is_active' => 1, 'sort' => 5,
        ])->assertRedirect(route('admin.reviews.index'));

        $this->get('/')->assertSee('Priya S.')->assertSee('the captain timed the sunset perfectly'); // …and cleared by the save
        $this->assertSame(1, AuditLog::query()->where('action', 'review.created')->count());

        $review = Review::query()->where('name', 'Priya S.')->sole();
        $this->put(route('admin.reviews.update', $review), ['name' => 'Priya S.', 'trip' => '', 'rating' => 4, 'quote' => $review->quote, 'is_active' => 0, 'sort' => 5])->assertRedirect();
        $this->get('/')->assertDontSee('Priya S.');
    }

    public function test_review_input_is_checked(): void
    {
        $this->actingAs($this->admin)->from(route('admin.reviews.create'))->post(route('admin.reviews.store'), [
            'name' => '<b>Bold</b>', 'rating' => 6, 'quote' => str_repeat('Long words. ', 30), 'is_active' => 1, 'sort' => -1,
        ])->assertSessionHasErrors(['name', 'rating', 'quote', 'sort']);
        $this->assertSame(6, Review::query()->count());

        $this->from('/admin/reviews')->put(route('admin.reviews.rating'), ['rating' => '4.75', 'rating_count' => '<script>'])->assertSessionHasErrors(['rating', 'rating_count']);
        $this->assertSame(49, app(SettingsService::class)->get('rating_tenths'));
    }

    public function test_deleting_a_review_needs_the_password_and_is_logged(): void
    {
        $review = Review::query()->where('name', 'Daniel R.')->sole();
        $this->actingAs($this->admin)->from(route('admin.reviews.edit', $review))
            ->delete(route('admin.reviews.destroy', $review), ['reason' => 'The guest asked us to take it down.', 'password' => 'wrong-password', 'dialog' => 'destroy-record'])
            ->assertRedirect()->assertSessionHasErrorsIn('sensitive', 'password');
        $this->assertModelExists($review);

        $this->delete(route('admin.reviews.destroy', $review), ['reason' => 'The guest asked us to take it down.', 'password' => 'password', 'dialog' => 'destroy-record'])
            ->assertRedirect(route('admin.reviews.index'));
        $this->assertModelMissing($review);
        $this->assertSame('The guest asked us to take it down.', AuditLog::query()->where('action', 'review.deleted')->sole()->reason);
        $this->get('/')->assertDontSee('Daniel R.');
    }

    public function test_the_overall_rating_shows_on_the_home_page(): void
    {
        $this->actingAs($this->admin)->put(route('admin.reviews.rating'), ['rating' => '4.7', 'rating_count' => '900+'])->assertRedirect(route('admin.reviews.index'));
        $this->get('/')->assertSeeInOrder(['Rated 4.7', 'from', '900+', 'guest reviews'], false);

        $this->put(route('admin.reviews.rating'), ['rating' => '4.8', 'rating_count' => ''])->assertRedirect();
        $this->get('/')->assertSee('Rated 4.8')->assertSee('by our guests')->assertSee('Loved by <em>happy crews</em>', false);
        $this->assertSame(2, AuditLog::query()->where('action', 'settings.updated')->count());
    }

    public function test_questions_show_where_they_are_ticked(): void
    {
        $this->actingAs($this->admin)->post(route('admin.faqs.store'), [
            'question' => 'Is there parking at the harbor?', 'answer' => 'Yes — each harbor has paid parking a short walk from the dock.', 'on_home' => 0, 'on_contact' => 1, 'is_active' => 1, 'sort' => 1,
        ])->assertRedirect(route('admin.faqs.index'));

        $this->get('/contact')->assertSee('Is there parking at the harbor?');
        $this->get('/')->assertDontSee('Is there parking at the harbor?');
        $this->get('/admin/faqs?place=contact')->assertOk()->assertSee('Is there parking at the harbor?')->assertDontSee('How far in advance should I book?');
        $this->get('/admin/faqs?place=<script>')->assertOk()->assertSee('How far in advance should I book?'); // an unknown filter shows all

        Faq::query()->update(['is_active' => false]); // a mass update: no model events, so clear the cache as the code must
        PublicCatalog::flush();
        $this->get('/')->assertOk()->assertDontSee('Questions before you set sail?'); // nothing shown: no FAQ section
        $this->get('/contact')->assertOk()->assertDontSee('Quick answers');
    }
}
