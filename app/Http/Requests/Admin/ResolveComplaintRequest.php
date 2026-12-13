<?php

namespace App\Http\Requests\Admin;

use App\Enums\ComplaintResolution;
use App\Rules\PlainText;
use App\Services\ComplaintService;
use App\Support\Money;
use Illuminate\Validation\Rule;

/**
 * The admin decides a guest's report (POST /admin/complaints/{complaint}/resolve, PLAN 7.4): the outcome, the
 * deduction and / or refund in dollars when the outcome takes one (ComplaintService checks them against the trip's
 * owner earnings and what is left of the payment), the note the guest and the owner are told, a reason for the audit
 * log and the password. D29 (8.4): an optional deduction from our captain's pay for that trip (not with a rejection).
 */
class ResolveComplaintRequest extends SensitiveActionRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('resolve-complaints') && $this->user()->can('issue-refunds');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $deducts = array_map(fn (ComplaintResolution $outcome) => $outcome->value, array_filter(ComplaintResolution::cases(), fn (ComplaintResolution $outcome) => $outcome->deducts()));
        $refunds = array_map(fn (ComplaintResolution $outcome) => $outcome->value, array_filter(ComplaintResolution::cases(), fn (ComplaintResolution $outcome) => $outcome->refunds()));

        return parent::rules() + [
            'outcome' => ['required', 'string', Rule::in(array_keys(self::outcomes()))],
            'deduction' => [Rule::excludeIf(! in_array($this->input('outcome'), $deducts, true)), 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000'],
            'amount' => [Rule::excludeIf(! in_array($this->input('outcome'), $refunds, true)), 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000'],
            'captain_deduction' => [Rule::excludeIf($this->input('outcome') === ComplaintService::REJECT), 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000'],
            'note' => ['required', 'string', 'min:10', 'max:1000', new PlainText],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'outcome.required' => 'Please choose an outcome.',
            'outcome.in' => 'Please choose an outcome.',
            'deduction.required' => 'Enter the amount to deduct.',
            'amount.required' => 'Enter the amount to refund.',
            'captain_deduction.min' => 'Leave it empty, or deduct at least $0.01.',
            'note.required' => 'Write what the guest and the owner are told.',
            'note.min' => 'Please write a little more (at least 10 characters).',
        ];
    }

    /** @return array<string, string> outcome => what the choice says */
    public static function outcomes(): array
    {
        return [
            ComplaintResolution::NoAction->value => 'No action — release the earnings',
            ComplaintResolution::Deduction->value => 'Deduct from the owner',
            ComplaintResolution::Refund->value => 'Refund the guest',
            ComplaintResolution::DeductionAndRefund->value => 'Deduct and refund',
            ComplaintService::REJECT => 'Reject the complaint',
        ];
    }

    public function outcome(): string
    {
        return (string) $this->validated('outcome');
    }

    public function deductionCents(): int
    {
        return (int) Money::toCents($this->validated('deduction') ?? 0);
    }

    public function captainDeductionCents(): int
    {
        return (int) Money::toCents($this->validated('captain_deduction') ?? 0);
    }

    public function refundCents(): int
    {
        return (int) Money::toCents($this->validated('amount') ?? 0);
    }

    public function note(): string
    {
        return trim((string) $this->validated('note'));
    }
}
