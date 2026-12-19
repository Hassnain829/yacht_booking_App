<?php

namespace Tests\Feature\Phase10;

use App\Http\Requests\Admin\HomePageRequest;
use App\Http\Requests\Admin\PageCopyRequest;
use App\Models\AuditLog;
use App\Models\GalleryPhoto;
use App\Models\SiteContent;
use App\Models\User;
use App\Services\PublicCatalog;
use App\Services\SiteContentService;
use App\Support\IconNames;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SeedsPublicCatalog;
use Tests\TestCase;

/**
 * Phase 10.C.3–10.C.4 — the home page, About / Experiences / Contact copy and the home gallery are edited in Admin →
 * Website. The designed copy is the default (the site looks the same until someone edits it), every default fits its
 * limit, a save shows at once and is audit-logged with only what changed, headings mark their gold words with *stars*
 * (escaped first), a replaced upload is deleted, and only admins get in.
 */
class WebsiteContentTest extends TestCase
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

    /** The home form as the admin screen sends it, from the current copy. @param  array<string, mixed>  $changes  @return array<string, mixed> */
    private function homeForm(array $changes = []): array
    {
        $home = app(SiteContentService::class)->get('home');
        $form = collect($home)->except(['trusted_by'])->map(fn ($value) => is_array($value)
            ? array_map(fn (array $row) => array_diff_key($row, ['image' => true]), $value)
            : $value)->all();

        return array_replace_recursive($form + ['trusted_by_text' => implode("\n", $home['trusted_by'])], $changes);
    }

    /** @param  array<string, mixed>  $changes  @return array<string, mixed> */
    private function pagesForm(array $changes = []): array
    {
        $content = app(SiteContentService::class);

        return array_replace_recursive(['about' => $content->get('about'), 'experiences' => $content->get('experiences'), 'contact' => $content->get('contact')], $changes);
    }

    public function test_the_designed_copy_fits_every_limit(): void
    {
        $check = function (array $copy, array $limits, string $page): void {
            foreach ($limits as $field => $max) {
                [$list, $key] = str_contains($field, '.') ? explode('.', $field) : [null, $field];
                $values = $list === null ? [$copy[$key]] : array_column($copy[$list], $key);
                if ($field === 'trusted_by') {
                    $values = $copy['trusted_by'];
                }
                foreach ($values as $value) {
                    $this->assertLessThanOrEqual($max, mb_strlen((string) $value), "{$page}.{$field}: “{$value}”");
                }
            }
        };
        $check(SiteContentService::DEFAULTS['home'], HomePageRequest::LIMITS, 'home');
        foreach (PageCopyRequest::LIMITS as $page => $limits) {
            $check(SiteContentService::DEFAULTS[$page], $limits, $page);
        }
        foreach (SiteContentService::DEFAULTS['home']['why'] as $reason) {
            $this->assertContains($reason['icon'], IconNames::PICKER, 'the form can save the designed icons');
        }
        foreach (HomePageRequest::COUNTS as $list => $count) {
            $this->assertCount($count, SiteContentService::DEFAULTS['home'][$list], $list);
        }
    }

    public function test_only_admins_edit_the_website(): void
    {
        $this->get('/admin/website/home')->assertRedirect('/login');
        $this->put('/admin/website/pages', $this->pagesForm())->assertRedirect('/login');

        $customer = User::factory()->create();
        foreach (['/admin/website/home', '/admin/website/pages', '/admin/gallery'] as $url) {
            $this->actingAs($customer)->get($url)->assertForbidden();
        }
        $this->actingAs($customer)->put('/admin/website/home', $this->homeForm(['hero_title' => 'Hacked']))->assertForbidden();
        $this->assertSame(0, SiteContent::query()->count());

        $this->actingAs($this->admin)->get('/admin/website/home')->assertOk()->assertSee('Your Private Yacht *on Lake Michigan*')->assertSee('data-counter', false);
        $this->get('/admin/website/pages')->assertOk()->assertSee('{harbors}');
        $this->get('/admin/gallery')->assertOk()->assertSee('Skyline at dusk');
    }

    public function test_the_home_page_shows_what_the_admin_saved(): void
    {
        $this->get('/')->assertOk()->assertSee('Your Private Yacht')->assertSee('Loop Capital Co.'); // the designed copy, cached now

        $this->actingAs($this->admin)->put('/admin/website/home', $this->homeForm([
            'hero_title' => "Tom & Jerry's *yacht day*",
            'stats' => [0 => ['value' => 30, 'suffix' => 'K+', 'label' => 'Happy guests']],
            'trusted_by_text' => "Acme Corp\n\n  Globex  ",
            'tiles' => [1 => ['experience' => '', 'title' => 'Hidden river tile'], 0 => ['photo' => UploadedFile::fake()->image('tile.jpg', 900, 1200)]],
            'why' => [0 => ['icon' => 'heart', 'title' => 'Captains who care']],
        ]))->assertRedirect('/admin/website/home')->assertSessionHasNoErrors();

        $saved = SiteContent::query()->where('key', 'home')->sole()->value;
        $this->assertEqualsCanonicalizing(['hero_title', 'stats', 'trusted_by', 'tiles', 'why'], array_keys($saved), 'only what changed is stored');
        $this->assertSame(['Acme Corp', 'Globex'], $saved['trusted_by']);
        Storage::disk('public')->assertExists($saved['tiles'][0]['image']);
        $this->assertStringStartsWith('content/', $saved['tiles'][0]['image']);

        $audit = AuditLog::query()->where('action', 'content.updated')->sole();
        $this->assertSame('home', $audit->after['page']);
        $this->assertArrayNotHasKey('cta_title', $audit->after);

        $this->get('/')->assertOk()
            ->assertSee('Tom &amp; Jerry&#039;s <br class="hidden sm:block"><em>yacht day</em>', false) // escaped, then the accent
            ->assertSee('data-count="30" data-suffix="K+"', false)->assertSee('Happy guests')
            ->assertSee('Acme Corp')->assertDontSee('Loop Capital Co.')
            ->assertDontSee('Hidden river tile') // no experience: the tile is left out
            ->assertSee('/storage/'.$saved['tiles'][0]['image'], false)
            ->assertSee('Captains who care');
    }

    public function test_a_replaced_photo_is_deleted_but_never_a_design_photo(): void
    {
        $this->actingAs($this->admin)->put('/admin/website/home', $this->homeForm(['tiles' => [0 => ['photo' => UploadedFile::fake()->image('a.jpg', 900, 1200)]]]))->assertSessionHasNoErrors();
        $first = app(SiteContentService::class)->get('home')['tiles'][0]['image'];

        $this->put('/admin/website/home', $this->homeForm(['tiles' => [0 => ['photo' => UploadedFile::fake()->image('b.jpg', 900, 1200)]]]))->assertSessionHasNoErrors();
        $second = app(SiteContentService::class)->get('home')['tiles'][0]['image'];

        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);
        $this->assertFileExists(public_path('images/site/river-tour.webp'), 'the design photos are untouched');
    }

    public function test_home_input_is_checked(): void
    {
        $this->actingAs($this->admin)->from('/admin/website/home')->put('/admin/website/home', $this->homeForm([
            'hero_title' => str_repeat('Long ', 20),
            'cta_title' => 'One *star only',
            'experiences_title' => '<b>Bold</b>',
            'tiles' => [0 => ['experience' => 'sunset', 'photo' => UploadedFile::fake()->image('small.jpg', 400, 300)], 1 => ['experience' => 'sunset'], 2 => ['experience' => 'no-such-trip']],
            'why' => [0 => ['icon' => 'skull']],
        ]))->assertRedirect('/admin/website/home')
            ->assertSessionHasErrors(['hero_title', 'cta_title', 'experiences_title', 'tiles.0.photo', 'tiles.1.experience', 'tiles.2.experience', 'why.0.icon']);

        $form = $this->homeForm();
        array_pop($form['stats']); // three numbers where the design has four
        $this->put('/admin/website/home', $form)->assertSessionHasErrors('stats');
        $this->assertSame(0, SiteContent::query()->count(), 'nothing saved');
    }

    public function test_the_about_experiences_and_contact_pages_show_what_the_admin_saved(): void
    {
        $this->actingAs($this->admin)->put('/admin/website/pages', $this->pagesForm([
            'about' => ['hero_title' => 'Lake people, *at heart*', 'story_2' => 'We now sail from {harbors}.', 'since_year' => 2012, 'promises' => [1 => ['title' => 'Know the lake']]],
            'experiences' => ['hero_title' => 'Ways to *sail*'],
            'contact' => ['hero_text' => 'Write to us — a real person answers.'],
        ]))->assertRedirect('/admin/website/pages')->assertSessionHasNoErrors();

        $this->assertSame(3, AuditLog::query()->where('action', 'content.updated')->count(), 'one entry a page');
        $harbors = app(PublicCatalog::class)->harbors()->count();
        $this->get('/about')->assertOk()->assertSee('Lake people, <em>at heart</em>', false)->assertSee('2012')->assertSee('Know the lake')
            ->assertSee('We now sail from '.($harbors === 1 ? 'our Chicago harbor' : strtolower(['One', 'Two', 'Three', 'Four', 'Five', 'Six'][$harbors - 1]).' Chicago harbors').'.')
            ->assertDontSee('{harbors}');
        $this->get('/experiences')->assertOk()->assertSee('Ways to <em>sail</em>', false);
        $this->get('/contact')->assertOk()->assertSee('Write to us — a real person answers.');

        $this->from('/admin/website/pages')->put('/admin/website/pages', $this->pagesForm(['about' => ['since_year' => 1800, 'story_1' => str_repeat('x', 700)]]))
            ->assertSessionHasErrors(['about.since_year', 'about.story_1']);
    }

    public function test_the_gallery_shows_the_first_eight_shown_photos(): void
    {
        $this->assertSame(8, GalleryPhoto::query()->count(), 'the old gallery is carried over');
        $this->get('/')->assertSee('Skyline at dusk');

        $this->actingAs($this->admin)->post('/admin/gallery', ['image' => UploadedFile::fake()->image('deck.jpg', 1400, 900), 'alt' => 'Guests on the bow at sunset', 'caption' => 'On deck', 'is_active' => 1, 'sort' => 1])
            ->assertRedirect('/admin/gallery');
        $photo = GalleryPhoto::query()->where('alt', 'Guests on the bow at sunset')->sole();
        Storage::disk('public')->assertExists($photo->image_path);
        $this->get('/')->assertSee('On deck')->assertSee('/storage/'.$photo->image_path, false)
            ->assertDontSee('Back at the harbor'); // now ninth: no room on the home page

        $this->from('/admin/gallery/create')->post('/admin/gallery', ['image' => UploadedFile::fake()->image('tiny.jpg', 600, 400), 'alt' => 'Too small', 'is_active' => 1, 'sort' => 2])->assertSessionHasErrors('image');
        $this->from('/admin/gallery/create')->post('/admin/gallery', ['alt' => 'No photo', 'is_active' => 1, 'sort' => 2])->assertSessionHasErrors('image');

        $this->delete(route('admin.gallery.destroy', $photo), ['reason' => 'Replaced by a better photo.', 'password' => 'wrong', 'dialog' => 'destroy-record'])->assertSessionHasErrorsIn('sensitive', 'password');
        $this->delete(route('admin.gallery.destroy', $photo), ['reason' => 'Replaced by a better photo.', 'password' => 'password', 'dialog' => 'destroy-record'])->assertRedirect('/admin/gallery');
        $this->assertModelMissing($photo);
        Storage::disk('public')->assertMissing($photo->image_path);

        GalleryPhoto::query()->update(['is_active' => false]);
        PublicCatalog::flush();
        $this->get('/')->assertOk()->assertDontSee('Moments from the water');
    }
}
