<?php

namespace App\Http\Requests\Listing;

use App\Rules\PlainText;
use App\Support\Listing\ListingChecklist;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Let's get you and your boat peer-to-peer insurance" (PLAN 6.3, recreational insurance only): the Buoy-style
 * questions about the owner, kept for the insurer (D24: the client signs with Buoy later).
 */
class InsuranceOwnerRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        $rules = [
            'years' => ['required', 'integer', 'between:0,80'],
            'company' => ['nullable', 'string', 'max:120', new PlainText],
        ];
        foreach (ListingChecklist::OWNER_QUESTIONS as $question) {
            $rules[$question] = ['required', 'string', Rule::in(['yes', 'no'])];
        }

        return $rules;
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

    /** @return array<string, int|string|null> */
    public function answers(): array
    {
        $answers = ['years' => (int) $this->validated('years'), 'company' => $this->text('company')];
        foreach (ListingChecklist::OWNER_QUESTIONS as $question) {
            $answers[$question] = (string) $this->validated($question);
        }

        return $answers;
    }
}
