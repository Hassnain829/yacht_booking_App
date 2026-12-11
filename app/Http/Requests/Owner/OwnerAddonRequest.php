<?php

namespace App\Http\Requests\Owner;

use App\Enums\AddonUnit;
use App\Rules\PlainText;
use App\Support\Money;
use Illuminate\Validation\Rule;

/**
 * An owner's own add-on (PLAN 6.5, Boatsetter-style): a type from our list, its name and description, the price
 * (per booking, per guest or per hour) and the most that can be charged (guests or hours). Paid to the owner.
 */
class OwnerAddonRequest extends ManageBoatRequest
{
    protected function prepareForValidation(): void
    {
        $price = $this->input('price');
        $this->merge(['price' => is_string($price) ? str_replace([',', '$'], '', trim($price)) : $price]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(array_keys(config('listing.addon_types')))],
            'name' => ['required', 'string', 'max:80', new PlainText],
            'description' => ['nullable', 'string', 'max:255', new PlainText],
            'price' => ['required', 'string', 'max:9', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'unit' => ['required', Rule::enum(AddonUnit::class)],
            'max_quantity' => ['required', 'integer', 'between:1,99'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['price.regex' => 'Enter an amount in dollars, like 150.'];
    }

    /** @return array{type: string, name: string, description: ?string, price_cents: int, unit: string, max_quantity: int, is_active: bool} */
    public function addon(): array
    {
        $description = trim((string) $this->validated('description'));

        return [
            'type' => (string) $this->validated('type'),
            'name' => trim((string) $this->validated('name')),
            'description' => $description === '' ? null : $description,
            'price_cents' => (int) Money::toCents($this->validated('price')),
            'unit' => (string) $this->validated('unit'),
            'max_quantity' => (int) $this->validated('max_quantity'),
            'is_active' => (bool) ($this->validated('is_active') ?? false),
        ];
    }
}
