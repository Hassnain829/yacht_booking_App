<?php

namespace App\Http\Requests\Admin;

use App\Models\Boat;
use App\Models\Experience;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Approve & publish an owner listing (PLAN 6.4): the admin confirms the hourly rate, the captain's rate guests pay per
 * hour, the owner's commission (empty = Settings → commission), the boat's address on the site (slug) and the
 * experiences it offers — plus the reason and password of every sensitive action.
 */
class ApproveListingRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        $boat = $this->route('boat');
        Gate::authorize('reviewListing', $boat instanceof Boat ? $boat : abort(404));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $boat = $this->route('boat');
        $limits = config('listing.pricing');

        return parent::rules() + [
            'hourly_rate' => ['required', 'numeric', 'decimal:0,2', 'between:'.($limits['hourly_min_cents'] / 100).','.($limits['hourly_max_cents'] / 100)],
            'captain_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,5000'],
            'commission' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,50'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'not_regex:/^draft-/', Rule::unique('boats', 'slug')->ignore($boat instanceof Boat ? $boat->getKey() : null)],
            'experiences' => ['nullable', 'array', 'max:50'],
            'experiences.*' => ['string', 'distinct', Rule::exists('experiences', 'slug')->where('is_active', true)->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'slug.regex' => 'Use lowercase letters, numbers and single dashes only.',
            'slug.not_regex' => 'Choose the address the boat will have on the site.',
            'slug.unique' => 'Another boat already uses this address.',
        ];
    }

    /** @return array{hourly_rate_cents: int, captain_rate_cents: int, commission_bp: ?int, slug: string, experiences: list<int>} */
    public function confirmed(): array
    {
        $slugs = (array) ($this->validated('experiences') ?? []);

        return [
            'hourly_rate_cents' => (int) Money::toCents($this->validated('hourly_rate')),
            'captain_rate_cents' => (int) Money::toCents($this->validated('captain_rate')),
            'commission_bp' => Money::toBasisPoints($this->validated('commission')),
            'slug' => (string) $this->validated('slug'),
            'experiences' => Experience::query()->whereIn('slug', $slugs)->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ];
    }
}
