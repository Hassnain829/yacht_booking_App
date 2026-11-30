<?php

namespace App\Http\Requests\Listing;

use App\Rules\PlainText;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * "Your insurance policy" (PLAN 6.3, both insurance types until the Buoy cover comes, D24): carrier, policy number,
 * expiry (still valid, at most five years out), liability (commercial) and the owner's certification. The
 * certificate itself is uploaded on its own (CertificateRequest); the admin checks it before approving (6.4).
 */
class PolicyRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        $commercial = $this->boat()->insurance?->insurance_type === 'commercial';

        return [
            'carrier' => ['required', 'string', 'max:120', new PlainText],
            'policy' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\/-]{2,59}$/'],
            'expires' => ['required', 'date_format:Y-m-d', 'after:today', 'before:'.now()->addYears(5)->toDateString()],
            'liability' => [Rule::requiredIf($commercial), 'nullable', 'string', Rule::in(config('listing.liability'))],
            'certify' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'policy.regex' => 'Use letters, digits, spaces, dots, dashes or slashes (at least 3).',
            'expires.after' => 'Your policy must still be valid.',
            'certify.accepted' => 'Please confirm the policy details are true and current.',
        ];
    }

    public function carrier(): string
    {
        return (string) $this->text('carrier');
    }

    public function policyNumber(): string
    {
        return strtoupper((string) $this->text('policy'));
    }

    public function expiresOn(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', (string) $this->validated('expires'), config('app.display_timezone'))->startOfDay();
    }

    public function liability(): ?string
    {
        return $this->text('liability');
    }
}
