<?php

namespace App\Http\Requests\Owner;

use App\Enums\CaptainSource;
use App\Support\Money;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Durations & pricing in Manage a boat (PLAN 6.5, Boatsetter-style): the trip lengths offered and the minimum,
 * Suggested (our table) or Custom package prices per length, the hourly rate (lengths without a package price, and
 * "from $X/hr"), the weekend markup, fuel & cleaning, and — when the owner supplies the captain — the captain's price
 * per length. Dollars as typed; limits in config/listing.php `pricing`.
 */
class PricingSettingsRequest extends ManageBoatRequest
{
    private const DOLLARS = '/^\d{1,7}(\.\d{1,2})?$/';

    protected function prepareForValidation(): void
    {
        $clean = fn (mixed $value) => is_string($value) ? str_replace([',', '$'], '', trim($value)) : $value;
        $this->merge([
            'hourly' => $clean($this->input('hourly')),
            'cleaning_fee' => $clean($this->input('cleaning_fee')),
            'prices' => is_array($this->input('prices')) ? array_map($clean, $this->input('prices')) : $this->input('prices'),
            'captain_prices' => is_array($this->input('captain_prices')) ? array_map($clean, $this->input('captain_prices')) : $this->input('captain_prices'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $lengths = config('listing.durations');

        return [
            'mode' => ['required', 'string', Rule::in(['suggested', 'custom'])],
            'durations' => ['required', 'array', 'min:1', 'max:'.count($lengths)],
            'durations.*' => ['required', 'integer', 'distinct', Rule::in($lengths)],
            'min_hours' => ['required', 'integer', Rule::in($lengths)],
            'hourly' => ['required_if:mode,custom', 'nullable', 'string', 'max:10', 'regex:'.self::DOLLARS],
            'weekend_markup_bp' => ['required', 'integer', Rule::in(config('listing.pricing.weekend_markups_bp'))],
            'cleaning_fee' => ['nullable', 'string', 'max:10', 'regex:'.self::DOLLARS],
            'prices' => ['nullable', 'array', 'max:'.count($lengths)],
            'prices.*' => ['nullable', 'string', 'max:10', 'regex:'.self::DOLLARS],
            'captain_prices' => ['nullable', 'array', 'max:'.count($lengths)],
            'captain_prices.*' => ['nullable', 'string', 'max:10', 'regex:'.self::DOLLARS],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'durations.required' => 'Choose at least one trip length.',
            'hourly.required_if' => 'Enter your hourly rate.',
            '*.regex' => 'Enter an amount in dollars, like 450.',
            'prices.*.regex' => 'Enter an amount in dollars, like 1200.',
            'captain_prices.*.regex' => 'Enter an amount in dollars, like 250.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $data = $validator->getData();
            $limits = config('listing.pricing');
            $durations = array_map('intval', (array) $data['durations']);
            if (! in_array((int) $data['min_hours'], $durations, true)) {
                $validator->errors()->add('min_hours', 'Choose one of the lengths you offer.');
            }
            $range = fn (?int $cents, int $min, int $max) => $cents === null || ($cents >= $min && $cents <= $max);
            if ($data['mode'] === 'custom' && ! $range(Money::toCents($data['hourly']), $limits['hourly_min_cents'], $limits['hourly_max_cents'])) {
                $validator->errors()->add('hourly', 'Enter an hourly rate between '.Money::format($limits['hourly_min_cents'], 'never').' and '.Money::format($limits['hourly_max_cents'], 'never').'.');
            }
            if (! $range(Money::toCents($data['cleaning_fee'] ?? null), 0, $limits['cleaning_fee_max_cents'])) {
                $validator->errors()->add('cleaning_fee', 'Enter an amount up to '.Money::format($limits['cleaning_fee_max_cents'], 'never').'.');
            }
            $fields = $data['mode'] === 'custom' ? ['prices' => true, 'captain_prices' => false] : ['captain_prices' => false]; // Suggested: our table's prices
            foreach ($fields as $field => $required) {
                foreach ((array) ($data[$field] ?? []) as $hours => $dollars) {
                    if (! in_array((int) $hours, $durations, true) || (string) (int) $hours !== (string) $hours) {
                        continue; // a length not offered is ignored
                    }
                    $cents = Money::toCents($dollars);
                    if ($cents === null && $required && (int) $hours >= (int) $data['min_hours']) {
                        $validator->errors()->add("{$field}.{$hours}", 'Enter a price for this length.');
                    } elseif (! $range($cents, $limits['hourly_min_cents'], $limits['fixed_price_max_cents'])) {
                        $validator->errors()->add("{$field}.{$hours}", 'Enter a price between '.Money::format($limits['hourly_min_cents'], 'never').' and '.Money::format($limits['fixed_price_max_cents'], 'never').'.');
                    }
                }
            }
        }];
    }

    public function mode(): string
    {
        return (string) $this->validated('mode');
    }

    /** @return list<int> */
    public function durations(): array
    {
        $durations = array_map('intval', $this->validated('durations'));
        sort($durations);

        return $durations;
    }

    public function minHours(): int
    {
        return (int) $this->validated('min_hours');
    }

    public function hourlyCents(): int
    {
        return (int) Money::toCents($this->validated('hourly'));
    }

    public function weekendMarkupBp(): int
    {
        return (int) $this->validated('weekend_markup_bp');
    }

    public function cleaningCents(): int
    {
        return (int) Money::toCents($this->validated('cleaning_fee'));
    }

    /** @return array<int, int> hours → cents, for the lengths offered (empty boxes left out) */
    public function prices(string $field = 'prices'): array
    {
        if ($field === 'captain_prices' && $this->boat()->captain_source !== CaptainSource::Owner) {
            return [];
        }
        $prices = [];
        foreach ((array) ($this->validated($field) ?? []) as $hours => $dollars) {
            $cents = Money::toCents($dollars);
            if ($cents !== null && in_array((int) $hours, $this->durations(), true)) {
                $prices[(int) $hours] = $cents;
            }
        }

        return $prices;
    }
}
