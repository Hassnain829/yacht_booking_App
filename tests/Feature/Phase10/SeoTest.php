<?php

namespace Tests\Feature\Phase10;

use App\Models\AuditLog;
use App\Models\Faq;
use App\Models\SiteContent;
use App\Models\User;
use App\Services\PublicCatalog;
use App\Services\SiteContentService;
use App\Support\Seo;
use App\Support\StructuredData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SeedsPublicCatalog;
use Tests\TestCase;

/**
 * Phase 10.D — search & sharing. Every public page has its own title and description from Admin → Website → Search &
 * sharing (the designed ones until edited, each fitting search results), a share photo of exactly 1200 × 630 with an
 * absolute address, schema.org data built from what the page shows (escaped so admin text can't close the script),
 * the Search Console code, a sitemap that lists the owners' and captains' pages, and robots that keep only the
 * private areas out.
 */
class SeoTest extends TestCase
{
    use RefreshDatabase, SeedsPublicCatalog;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seedPublicCatalog();
        $this->admin = User::factory()->admin()->withTwoFactor()->create();
    }

    /** @param  array<string, mixed>  $changes  @return array<string, mixed> */
    private function form(array $changes = []): array
    {
        $saved = app(SiteContentService::class)->get('seo');
        $pages = [];
        foreach (array_keys(Seo::PAGES) as $page) {
            $pages[$page] = ['title' => $saved[$page.'_title'], 'description' => $saved[$page.'_description']];
        }

        return array_replace_recursive(['pages' => $pages, 'google_verification' => $saved['google_verification']], $changes);
    }

    /** @return array<string, mixed> the page's first JSON-LD block, decoded */
    private function jsonLd(string $html): array
    {
        $this->assertSame(1, preg_match('~<script type="application/ld\+json" nonce="[^"]*">(.*?)</script>~s', $html, $m), 'the page has its schema.org data');

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_designed_titles_and_descriptions_fit_search_results(): void
    {
        $defaults = SiteContentService::DEFAULTS['seo'];
        foreach (array_keys(Seo::PAGES) as $page) {
            $this->assertLessThanOrEqual(Seo::TITLE_MAX, mb_strlen($defaults[$page.'_title']), $page);
            $length = mb_strlen($defaults[$page.'_description']);
            $this->assertTrue($length >= 50 && $length <= Seo::DESCRIPTION_MAX, "{$page}: {$length} characters");
        }
        $this->assertFileExists(public_path($defaults['share_image']));
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path($defaults['share_image'])), 0, 2));
    }

    public function test_every_public_page_has_its_own_title_description_and_share_photo(): void
    {
        $titles = [];
        foreach (Seo::PAGES as $key => [, $route]) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $page = app(Seo::class)->page($key);
            $this->assertStringContainsString('<title>'.e($page['full_title']).'</title>', $html, $key);
            $this->assertStringContainsString('<meta name="description" content="'.e($page['description']).'">', $html, $key);
            $this->assertStringContainsString('<meta property="og:image" content="'.asset('images/site/share-default.jpg').'">', $html);
            $this->assertStringContainsString('<meta property="og:image:width" content="1200">', $html);
            $this->assertStringNotContainsString('{business}', $html);
            $titles[] = $page['full_title'];
        }
        $this->assertSame($titles, array_unique($titles), 'no two pages share a title');
        $this->assertStringStartsWith('Chicago Yacht Booking — ', $titles[0], 'the home page leads with the business name');
        $this->assertStringEndsWith(' — Chicago Yacht Booking', $titles[1]);

        // A boat's page: its own name, words and cover photo.
        $yacht = app(PublicCatalog::class)->yachts()->first();
        $this->get(route('yachts.show', $yacht->slug))->assertOk()
            ->assertSee('<meta property="og:image" content="'.asset($yacht->cover).'">', false)
            ->assertSee('<title>'.e($yacht->title), false);
    }

    public function test_schema_org_data_describes_the_business_the_boats_and_the_questions(): void
    {
        $home = $this->jsonLd($this->get('/')->assertOk()->getContent());
        $types = array_column($home['@graph'], '@type');
        $this->assertSame(['WebSite', 'LocalBusiness', 'FAQPage'], $types);
        $business = $home['@graph'][1];
        $this->assertSame('Chicago Yacht Booking', $business['name']);
        $this->assertSame(['@type' => 'PostalAddress', 'streetAddress' => 'DuSable Harbor', 'addressLocality' => 'Chicago', 'addressRegion' => 'IL', 'postalCode' => '60601', 'addressCountry' => 'US'], $business['address']);
        $this->assertSame('08:00', $business['openingHoursSpecification'][0]['opens']);
        $this->assertArrayNotHasKey('aggregateRating', $business, 'no self-awarded stars');
        $this->assertStringContainsString(' per hour', $business['priceRange']);

        $contact = $this->jsonLd($this->get('/contact')->assertOk()->getContent());
        $this->assertSame('LocalBusiness', $contact['@graph'][0]['@type']);

        $yacht = app(PublicCatalog::class)->yachts()->first();
        $boat = $this->jsonLd($this->get(route('yachts.show', $yacht->slug))->assertOk()->getContent());
        [$product, $breadcrumbs] = $boat['@graph'];
        $this->assertSame('Product', $product['@type']);
        $this->assertSame($yacht->title, $product['name']);
        $this->assertSame(number_format($yacht->hourly_rate_cents / 100, 2, '.', ''), $product['offers']['price'], 'the hourly rate the page shows');
        $this->assertSame('HUR', $product['offers']['priceSpecification']['unitCode']);
        $this->assertArrayNotHasKey('aggregateRating', $product);
        $this->assertSame(['Chicago Yacht Booking', 'Yachts', $yacht->title], array_column($breadcrumbs['itemListElement'], 'name'));
    }

    public function test_admin_text_cannot_break_out_of_the_schema_script(): void
    {
        Faq::query()->delete();
        Faq::factory()->create(['question' => 'Is it safe?</script><script>alert(1)</script>', 'answer' => 'Yes & "always" <b>safe</b>.']);
        PublicCatalog::flush();

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $u = fn (string $hex) => '\\'.'u'.$hex; // JSON's \\uXXXX escape, spelled out
        $this->assertStringContainsString($u('003C').'/script'.$u('003E').$u('003C').'script'.$u('003E'), $html);
        $data = $this->jsonLd($html);
        $this->assertSame('Is it safe?</script><script>alert(1)</script>', $data['@graph'][2]['mainEntity'][0]['name'], 'the text itself is kept');
        $this->assertSame('{"a":"'.$u('003C').'/b'.$u('003E').' '.$u('0026').' '.$u('0027').' '.$u('0022').'"}', StructuredData::json(['a' => '</b> & \' "']));
    }

    public function test_only_admins_edit_search_and_sharing(): void
    {
        $this->get('/admin/website/search')->assertRedirect('/login');
        $this->put('/admin/website/search', $this->form())->assertRedirect('/login');

        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/admin/website/search')->assertForbidden();
        $this->actingAs($customer)->put('/admin/website/search', $this->form(['pages' => ['home' => ['title' => 'Hacked']]]))->assertForbidden();
        $this->assertSame(0, SiteContent::query()->count());

        $this->actingAs($this->admin)->get('/admin/website/search')->assertOk()
            ->assertSee('Private Yacht Charters on Lake Michigan')->assertSee('data-seo-preview-title', false)->assertSee('data-counter', false);
    }

    public function test_a_save_shows_on_the_website_and_is_logged(): void
    {
        $this->actingAs($this->admin)->put('/admin/website/search', $this->form([
            'pages' => ['about' => ['title' => 'Our Chicago Crew', 'description' => 'Meet the {business} captains — local boaters who know every corner of the Chicago lakefront and river.']],
            'google_verification' => 'abc_DEF-123456789',
        ]))->assertRedirect('/admin/website/search')->assertSessionHas('status');

        $this->get('/about')->assertOk()
            ->assertSee('<title>Our Chicago Crew — Chicago Yacht Booking</title>', false)
            ->assertSee('Meet the Chicago Yacht Booking captains', false)
            ->assertSee('<meta name="google-site-verification" content="abc_DEF-123456789">', false);

        $log = AuditLog::query()->where('action', 'content.updated')->sole();
        $this->assertSame(['page' => 'seo', 'about_title' => 'Our Chicago Crew', 'about_description' => 'Meet the {business} captains — local boaters who know every corner of the Chicago lakefront and river.', 'google_verification' => 'abc_DEF-123456789'], $log->after);

        // The same form again changes nothing.
        $this->put('/admin/website/search', $this->form())->assertSessionHas('status', 'Nothing changed.');
        $this->assertSame(1, AuditLog::query()->where('action', 'content.updated')->count());
    }

    public function test_input_is_checked(): void
    {
        $this->actingAs($this->admin)->from('/admin/website/search')->put('/admin/website/search', $this->form([
            'pages' => [
                'home' => ['title' => str_repeat('a', Seo::TITLE_MAX + 1)],
                'about' => ['description' => 'Too short.'],
                'contact' => ['title' => '<script>alert(1)</script>'],
                'yachts' => ['description' => str_repeat('b', Seo::DESCRIPTION_MAX + 1)],
            ],
            'google_verification' => '<meta name="google-site-verification" content="x">',
        ]))->assertRedirect('/admin/website/search')->assertSessionHasErrors([
            'pages.home.title', 'pages.about.description', 'pages.contact.title', 'pages.yachts.description', 'google_verification',
        ]);

        // A page left out of the form is refused, not saved half-way.
        $form = $this->form();
        unset($form['pages']['captains']);
        $this->put('/admin/website/search', $form)->assertSessionHasErrors(['pages.captains.title', 'pages.captains.description']);

        // A tall photo would be blown up: refused.
        $this->put('/admin/website/search', $this->form() + ['share_photo' => UploadedFile::fake()->image('tall.jpg', 700, 1400)])->assertSessionHasErrors('share_photo');
        $this->assertSame(0, SiteContent::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_share_photo_is_cropped_to_a_jpeg_and_a_replaced_one_is_deleted(): void
    {
        $this->actingAs($this->admin)->put('/admin/website/search', $this->form() + ['share_photo' => UploadedFile::fake()->image('deck.png', 1600, 1000)])->assertSessionHasNoErrors();
        $first = app(SiteContentService::class)->get('seo')['share_image'];
        $this->assertMatchesRegularExpression('~^content/[0-9a-f-]{36}\.jpg$~', $first);
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], array_slice(getimagesizefromstring(Storage::disk('public')->get($first)), 0, 3));

        $this->get('/')->assertSee('<meta property="og:image" content="'.url('/storage/'.$first).'">', false);

        $this->put('/admin/website/search', $this->form() + ['share_photo' => UploadedFile::fake()->image('bow.jpg', 1300, 700)])->assertSessionHasNoErrors();
        $second = app(SiteContentService::class)->get('seo')['share_image'];
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);
        $this->assertFileExists(public_path('images/site/share-default.jpg'), 'the design photo is never deleted');
    }

    public function test_saving_is_rate_limited(): void
    {
        $this->actingAs($this->admin);
        for ($i = 0; $i < 30; $i++) {
            $this->put('/admin/website/search', $this->form())->assertRedirect();
        }
        $this->put('/admin/website/search', $this->form())->assertTooManyRequests();
    }

    public function test_the_sitemap_and_robots_list_the_owner_and_captain_pages(): void
    {
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.route('list-your-boat').'</loc>', $sitemap);
        $this->assertStringContainsString('<loc>'.route('captains.apply').'</loc>', $sitemap);
        $this->assertMatchesRegularExpression('~<loc>'.preg_quote(route('legal.terms'), '~').'</loc>\s*<lastmod>2026-11-21</lastmod>~', $sitemap);

        $this->app['env'] = 'production';
        $robots = $this->get(str_replace('http://', 'https://', route('robots')))->assertOk()->getContent(); // production forces https
        $this->assertStringContainsString("Disallow: /list-your-boat/\n", $robots);
        $this->assertStringNotContainsString("Disallow: /list-your-boat\n", $robots);
        $this->assertStringContainsString("Disallow: /captain/\n", $robots);
    }
}
