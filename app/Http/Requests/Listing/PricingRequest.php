<?php

namespace App\Http\Requests\Listing;

use App\Support\Money;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Set your price" (PLAN 6.3): the owner's hourly rate, minimum hours (one of the lengths offered), the weekend markup
 * (from our list), the fuel & cleaning fee and optional fixed prices per length. Dollars as typed ("1,250.50");
 * the limits are config/listing.php `pricing`. The admin confirms the price before the boat goes live (6.4).
 */
class PricingRequest extends ListingStepRequest
{
    private const DOLLARS = '/^\d{1,7}(\.\d{1,2})?$/';

    protected function prepareForValidation(): void
    {
        $clean = fn (mixed $value) => is_string($value) ? str_replace(',', '', trim($value)) : $value;
        $this->merge([
            'hourly' => $clean($this->input('hourly')),
            'cleaning_fee' => $clean($this->input('cleaning_fee')),
            'fixed' => is_array($this->input('fixed')) ? array_map($clean, $this->input('fixed')) : $this->input('fixed'),
        ]);
    }

    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        $offered = array_map('intval', $this->boat()->durations ?? []);

        return [
            'hourly' => ['required', 'string', 'max:10', 'regex:'.self::DOLLARS],
            'min_hours' => ['required', 'integer', Rule::in($offered)],
            'weekend_markup_bp' => ['required', 'integer', Rule::in(config('listing.pricing.weekend_markups_bp'))],
            'cleaning_fee' => ['nullable', 'string', 'max:10', 'regex:'.self::DOLLARS],
            'fixed' => ['nullable', 'array', 'max:'.count(config('listing.durations'))],
            'fixed.*' => ['nullable', 'string', 'max:10', 'regex:'.self::DOLLARS],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'hourly.required' => 'Enter your hourly rate.',
            'hourly.regex' => 'Enter an amount in dollars, like 380 or 380.50.',
            'cleaning_fee.regex' => 'Enter an amount in dollars, like 75.',
            'fixed.*.regex' => 'Enter an amount in dollars, like 1200.',
            'min_hours.in' => 'Choose one of the trip lengths you offer (previous step).',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $limits = config('listing.pricing');
            $data = $validator->getData();
            $hourly = (int) Money::toCents($data['hourly']);
            if ($hourly < $limits['hourly_min_cents'] || $hourly > $limits['hourly_max_cents']) {
                $validator->errors()->add('hourly', 'Enter an hourly rate between '.Money::format($limits['hourly_min_cents'], 'never').' and '.Money::format($limits['hourly_max_cents'], 'never').'.');
            }
            if ((int) Money::toCents($data['cleaning_fee'] ?? null) > $limits['cleaning_fee_max_cents']) {
                $validator->errors()->add('cleaning_fee', 'Enter an amount up to '.Money::format($limits['cleaning_fee_max_cents'], 'never').'.');
            }
            $offered = array_map('intval', $this->boat()->durations ?? []);
            foreach ((array) ($data['fixed'] ?? []) as $hours => $dollars) {
                $cents = Money::toCents($dollars);
                if (! in_array((int) $hours, $offered, true) || (string) (int) $hours !== (string) $hours) {
                    $validator->errors()->add('fixed', 'Fixed prices are only for the trip lengths you offer.');
                } elseif ($cents !== null && ($cents < $limits['hourly_min_cents'] || $cents > $limits['fixed_price_max_cents'])) {
                    $validator->errors()->add("fixed.{$hours}", 'Enter a price between '.Money::format($limits['hourly_min_cents'], 'never').' and '.Money::format($limits['fixed_price_max_cents'], 'never').'.');
                }
            }
        }];
    }

    public function hourlyCents(): int
    {
        return (int) Money::toCents($this->validated('hourly'));
    }

    public function minHours(): int
    {
        return (int) $this->validated('min_hours');
    }

    public function weekendMarkupBp(): int
    {
        return (int) $this->validated('weekend_markup_bp');
    }

    public function cleaningCents(): int
    {
        return (int) Money::toCents($this->validated('cleaning_fee'));
    }

    /** @return array<int, int> hours → cents (empty boxes left out) */
    public function fixedCents(): array
    {
        $fixed = [];
        foreach ((array) ($this->validated('fixed') ?? []) as $hours => $dollars) {
            $cents = Money::toCents($dollars);
            if ($cents !== null) {
                $fixed[(int) $hours] = $cents;
            }
        }

        return $fixed;
    }
}
