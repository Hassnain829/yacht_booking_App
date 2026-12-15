<?php

namespace Tests\Feature\Phase10;

use App\Models\Captain;
use App\Models\Experience;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 10.B.5 — admin data can't break the website's design: lengths that fit where a field shows (with live
 * counters), photos big enough for where they show, and a "Where it shows on the website" box on each form.
 */
class AdminDesignLimitsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = User::factory()->admin()->create();
    }

    /** @param  array<string, mixed>  $overrides  @return array<string, mixed> */
    private function experience(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Sunset Skyline Cruise', 'slug' => '', 'category' => 'sightseeing', 'icon' => 'sunset',
            'tagline' => 'Golden hour over Lake Michigan', 'description' => 'Watch the city light up.',
            'includes_text' => "Golden-hour departure\nSkyline photo stop", 'departs_from' => '17:30', 'departs_until' => '18:30',
            'weekdays' => [], 'season_starts_on' => '', 'season_ends_on' => '', 'extras' => [],
            'is_active' => '1', 'is_featured' => '0', 'sort' => '1', 'seo_title' => '', 'seo_description' => '',
        ], $overrides);
    }

    /** @param  array<string, mixed>  $overrides  @return array<string, mixed> */
    private function harbor(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Montrose Harbor', 'slug' => '', 'area' => 'Uptown', 'address' => '601 W Montrose Dr, Chicago, IL',
            'map_query' => 'Montrose Harbor Chicago', 'notes' => 'Park in lot B.', 'lat' => '', 'lng' => '',
            'is_active' => '1', 'owners_can_list' => '1', 'sort' => '5',
        ], $overrides);
    }

    /** @param  array<string, mixed>  $overrides  @return array<string, mixed> */
    private function addon(array $overrides = []): array
    {
        return array_merge(['name' => 'Champagne toast', 'slug' => '', 'description' => 'Two bottles on ice', 'icon' => 'wine', 'price' => '120', 'unit' => 'flat', 'max_quantity' => '2', 'is_active' => '1', 'sort' => '1'], $overrides);
    }

    public function test_experience_lengths_and_photo_size_fit_the_website(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/experiences', $this->experience(['name' => str_repeat('a', 41)]))->assertSessionHasErrors('name');
        $this->post('/admin/experiences', $this->experience(['tagline' => str_repeat('a', 71)]))->assertSessionHasErrors('tagline');
        $this->post('/admin/experiences', $this->experience(['description' => str_repeat('a', 451)]))->assertSessionHasErrors('description');
        $this->post('/admin/experiences', $this->experience(['includes_text' => implode("\n", array_map(fn ($i) => "Item {$i}", range(1, 9)))]))->assertSessionHasErrors('includes');
        $this->post('/admin/experiences', $this->experience(['includes_text' => str_repeat('a', 41)]))->assertSessionHasErrors('includes.0');
        $this->post('/admin/experiences', $this->experience(['image' => UploadedFile::fake()->image('small.jpg', 1200, 800)]))->assertSessionHasErrors('image');
        $this->assertSame(0, Experience::query()->count());

        $this->post('/admin/experiences', $this->experience([
            'name' => str_repeat('a', 40), 'tagline' => str_repeat('b', 70), 'description' => str_repeat('c', 450),
            'includes_text' => implode("\n", array_map(fn ($i) => str_pad("Item {$i}", 40, '.'), range(1, 8))),
            'image' => UploadedFile::fake()->image('wide.jpg', 1600, 1000),
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, Experience::query()->count());
    }

    public function test_harbor_and_add_on_lengths_fit_the_website(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/harbors', $this->harbor(['notes' => str_repeat('a', 161)]))->assertSessionHasErrors('notes');
        $this->post('/admin/harbors', $this->harbor(['name' => str_repeat('a', 41)]))->assertSessionHasErrors('name');
        $this->post('/admin/harbors', $this->harbor(['image' => UploadedFile::fake()->image('dock.jpg', 900, 600)]))->assertSessionHasErrors('image');
        $this->post('/admin/addons', $this->addon(['description' => str_repeat('a', 91)]))->assertSessionHasErrors('description');
        $this->post('/admin/addons', $this->addon(['name' => str_repeat('a', 41)]))->assertSessionHasErrors('name');
        $this->post('/admin/addons', $this->addon())->assertSessionHasNoErrors();
    }

    public function test_each_form_says_where_it_shows_and_counts_as_you_type(): void
    {
        $this->actingAs($this->admin);
        $this->get('/admin/experiences/create')->assertOk()
            ->assertSee('Where it shows on the website')->assertSee('Its name in the quick-book menu', false)
            ->assertSee('maxlength="40" data-counter', false)->assertSee('data-counter-lines="8"', false)
            ->assertSee('at least 1600 × 1000 px', false)->assertSee('Mark as featured')->assertDontSee('Feature it on the home page');
        $this->get('/admin/harbors/create')->assertOk()->assertSee('Where it shows on the website')->assertSee('maxlength="160" data-counter', false);
        $this->get('/admin/addons/create')->assertOk()->assertSee('Where it shows on the website')->assertSee('maxlength="90" data-counter', false);
        $this->get('/admin/boats/create')->assertOk()->assertSee('Where it shows on the website')->assertSee('Only a live boat shows on the website');

        $captain = Captain::factory()->create(['is_public' => true]);
        $this->get(route('admin.captains.edit', $captain))->assertOk()->assertSee('About page — Meet the crew')->assertSee('data-counter-soft="160"', false)
            ->assertSee('href="'.route('about').'"', false);
    }
}
