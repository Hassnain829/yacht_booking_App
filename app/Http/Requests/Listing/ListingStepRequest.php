<?php

namespace App\Http\Requests\Listing;

use App\Models\Boat;
use App\Services\ListingWizard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A step of the owner's listing wizard (PLAN 6.2): the owner's own draft (or a listing sent back for changes) —
 * anyone else's, or one already submitted, is a 404 (BoatPolicy::editListing). Every step may also say which step
 * the owner moves on to (`step`, from a whitelist), so coming back resumes there — only the very next one: skipping
 * ahead is refused before anything is saved (ListingWizard::canReach, 6.3).
 */
abstract class ListingStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        $boat = $this->route('boat');
        Gate::authorize('editListing', $boat instanceof Boat ? $boat : abort(404));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['step' => ['nullable', 'string', Rule::in(ListingWizard::STEPS)]] + $this->stepRules();
    }

    /** @return array<string, mixed> */
    abstract protected function stepRules(): array;

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $step = $this->input('step');
            if (is_string($step) && in_array($step, ListingWizard::STEPS, true) && ! ListingWizard::canReach($this->boat(), $step)) {
                $validator->errors()->add('step', 'Please finish the steps in order.');
            }
        }];
    }

    public function boat(): Boat
    {
        return $this->route('boat');
    }

    public function nextStep(): ?string
    {
        $step = $this->validated('step');

        return is_string($step) ? $step : null;
    }

    /** A trimmed text value, null when empty. */
    protected function text(string $key): ?string
    {
        $value = trim((string) $this->validated($key));

        return $value === '' ? null : $value;
    }

    protected function number(string $key): ?int
    {
        $value = $this->validated($key);

        return $value === null || $value === '' ? null : (int) $value;
    }
}
