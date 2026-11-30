<?php

namespace App\Http\Requests\Listing;

use App\Support\Listing\ListingChecklist;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "A few details about your boat" (PLAN 6.3, recreational insurance only): the boat's value in whole dollars and the
 * yes / no questions for the insurer. "Driven by a licensed captain?" is always yes (every trip is captained, D24).
 */
class InsuranceBoatRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        $rules = ['value' => ['required', 'integer', 'between:1,100000000']];
        foreach (ListingChecklist::BOAT_QUESTIONS as $question) {
            $rules[$question] = [$question === 'captained' ? 'nullable' : 'required', 'string', Rule::in(['yes', 'no'])];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['value.between' => "Enter the boat's market value in dollars."];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($this->boat()->insurance?->insurance_type !== 'recreational') {
                $validator->errors()->add('step', 'These questions are for recreational boat insurance.');
            }
        }];
    }

    public function valueCents(): int
    {
        return (int) $this->validated('value') * 100;
    }

    /** @return array<string, string> */
    public function answers(): array
    {
        $answers = [];
        foreach (ListingChecklist::BOAT_QUESTIONS as $question) {
            $answers[$question] = $question === 'captained' ? 'yes' : (string) $this->validated($question);
        }

        return $answers;
    }
}
