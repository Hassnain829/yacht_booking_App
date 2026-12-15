<?php

namespace Tests\Feature\Phase10;

use App\Enums\PromoAppliesTo;
use App\Enums\PromoType;
use App\Models\AuditLog;
use App\Models\Boat;
use App\Models\PromoCode;
use App\Models\User;
use App\Support\PromoBar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 10.B.3 — whole list rows open their record and empty lists say what to do next; 10.B.4 — the website's
 * promo bar comes from Admin → Promo codes: one code at a time, its own message, shown only while the code works.
 */
class AdminListsAndPromoBarTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-05-03 10:00:00', 'America/Chicago'));
        $this->admin = User::factory()->admin()->create();
    }

    private function code(string $code, array $overrides = []): PromoCode
    {
        return PromoCode::query()->create(array_merge(['code' => $code, 'type' => PromoType::Percent, 'value' => 1000, 'applies_to' => PromoAppliesTo::Charter, 'is_active' => true], $overrides));
    }

    /** @param  array<string, mixed>  $overrides  @return array<string, mixed> */
    private function form(string $code, array $overrides = []): array
    {
        return array_merge(['code' => $code, 'type' => 'percent', 'amount' => '15', 'applies_to' => 'charter', 'is_active' => '1', 'in_promo_bar' => '1', 'promo_bar_text' => 'Summer is here — save 15% with code'], $overrides);
    }

    /* ------------------------------------------------------------------ 10.B.3 */

    public function test_list_rows_open_their_record_and_empty_lists_offer_the_next_step(): void
    {
        $boat = Boat::factory()->create(['title' => 'The Azure']);
        $this->actingAs($this->admin)->get('/admin/boats')->assertOk()
            ->assertSee('<tr data-href="'.route('admin.boats.edit', $boat).'">', false);
        $this->get('/admin/users')->assertOk()->assertSee('<tr data-href="'.route('admin.users.show', $this->admin).'">', false);

        $this->get('/admin/harbors')->assertOk()->assertSee('No harbors yet')->assertSee('Add the first harbor')->assertSee('href="'.route('admin.harbors.create').'"', false);
        $this->get('/admin/harbors?q=zzz')->assertOk()->assertSee('No harbors match')->assertSee('Clear filters');
        $this->get('/admin/harbors?view=trash')->assertOk()->assertSee('The Trash is empty.');
        $this->get('/admin/bookings')->assertOk()->assertSee('No bookings yet.')->assertSee('A booking appears here as soon as a guest pays');
    }

    /* ------------------------------------------------------------------ 10.B.4 */

    public function test_the_admin_puts_one_code_in_the_bar_and_the_website_shows_it(): void
    {
        $old = $this->code('WELCOME10', ['in_promo_bar' => true, 'promo_bar_text' => 'Early-bird pricing — save 10% with code']);
        $this->get('/about')->assertOk()->assertSee('id="promo-bar"', false)->assertSee('Early-bird pricing — save 10% with code')->assertSee('WELCOME10');

        $this->actingAs($this->admin)->post('/admin/promo-codes', $this->form('summer15'))
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'SUMMER15 is in the promo bar now, instead of WELCOME10.'));

        $this->assertFalse($old->fresh()->in_promo_bar, 'one code at a time');
        $this->assertSame(1, PromoCode::query()->where('in_promo_bar', true)->count());
        $this->assertTrue(AuditLog::query()->where('action', 'like', 'promo_code.%')->get()->contains(fn ($log) => ($log->before['in_promo_bar'] ?? null) === true), 'the old code losing the bar is in the audit log');

        $this->get('/about')->assertSee('Summer is here — save 15% with code')->assertSee('SUMMER15')->assertDontSee('Early-bird pricing');
        $this->get('/admin/promo-codes')->assertSee('Showing now')->assertSee('In the promo bar');
    }

    public function test_the_bar_hides_itself_when_the_code_stops_working(): void
    {
        $code = $this->code('SUMMER15', ['in_promo_bar' => true, 'promo_bar_text' => 'Save 15% with code', 'ends_at' => CarbonImmutable::parse('2027-05-10 23:59:59', 'America/Chicago')->utc()]);
        $bar = app(PromoBar::class);
        $this->assertNotNull($bar->current());

        $this->travelTo(CarbonImmutable::parse('2027-05-11 00:00:01', 'America/Chicago'));
        $this->assertNull($bar->current(), 'after its last day');
        $this->get('/about')->assertDontSee('id="promo-bar"', false);

        $this->travelTo(CarbonImmutable::parse('2027-05-03 10:00:00', 'America/Chicago'));
        $code->update(['is_active' => false]);
        $this->assertNull($bar->current(), 'turned off');

        $code->update(['is_active' => true, 'max_redemptions' => 5]);
        PromoCode::query()->whereKey($code->id)->update(['redemptions_count' => 5]); // as PromoService counts (no model events)
        PromoBar::forget();
        $this->assertNull($bar->current(), 'used up');

        $code->update(['max_redemptions' => null]);
        $code->delete();
        $this->assertNull($bar->current(), 'in the Trash');
    }

    public function test_the_bar_message_is_checked_and_closing_the_bar_lasts_until_the_message_changes(): void
    {
        $this->actingAs($this->admin)->post('/admin/promo-codes', $this->form('summer15', ['promo_bar_text' => '']))->assertSessionHasErrors('promo_bar_text');
        $this->post('/admin/promo-codes', $this->form('summer15', ['promo_bar_text' => str_repeat('a', 91)]))->assertSessionHasErrors('promo_bar_text');
        $this->post('/admin/promo-codes', $this->form('summer15', ['promo_bar_text' => 'Save <b>big</b>']))->assertSessionHasErrors('promo_bar_text');
        $this->post('/admin/promo-codes', $this->form('summer15', ['in_promo_bar' => '0', 'promo_bar_text' => '']))->assertSessionHasNoErrors();

        $code = PromoCode::query()->where('code', 'SUMMER15')->sole();
        $this->put("/admin/promo-codes/{$code->ulid}", $this->form('summer15'))->assertSessionHasNoErrors();
        $id = app(PromoBar::class)->current()['id'];
        $this->withUnencryptedCookie('promo_hidden', $id)->get('/about')->assertDontSee('id="promo-bar"', false);

        $this->put("/admin/promo-codes/{$code->ulid}", $this->form('summer15', ['promo_bar_text' => 'Last days — save 15% with code']))->assertSessionHasNoErrors();
        $this->withUnencryptedCookie('promo_hidden', $id)->get('/about')->assertSee('id="promo-bar"', false)->assertSee('Last days — save 15% with code');

        // A request without the bar fields (not the form) leaves the bar as it was.
        $this->put("/admin/promo-codes/{$code->ulid}", collect($this->form('summer15'))->except(['in_promo_bar', 'promo_bar_text'])->all())->assertSessionHasNoErrors();
        $this->assertTrue($code->fresh()->in_promo_bar);
    }
}
