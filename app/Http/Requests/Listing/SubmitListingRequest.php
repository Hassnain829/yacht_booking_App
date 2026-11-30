<?php

namespace App\Http\Requests\Listing;

/**
 * "Submit" on the review page (PLAN 6.3): the phone number our team reaches the owner on (saved on their account) and
 * their agreement to our standards. Everything else is checked again from the database (ListingReviewService::submit).
 */
class SubmitListingRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+().\s-]+$/', 'regex:/(?:\D*\d){10,}/'],
            'standards' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.required' => 'Add a mobile number so our team can reach you about your listing.',
            'phone.regex' => 'Enter a phone number with at least 10 digits, like (312) 555-0100.',
            'standards.accepted' => 'Please agree to our standards to submit.',
        ];
    }

    public function phone(): string
    {
        return (string) $this->text('phone');
    }
}
