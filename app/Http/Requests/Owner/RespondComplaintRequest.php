<?php

namespace App\Http\Requests\Owner;

use App\Models\BookingComplaint;
use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The owner's response to a guest's report (PATCH /owner/complaints/{complaint}, PLAN 7.4): plain text, once, while
 * the report is open (ComplaintService). Only a report about the owner's own trip (else 404).
 */
class RespondComplaintRequest extends FormRequest
{
    public function authorize(): bool
    {
        $complaint = $this->route('complaint');
        Gate::authorize('respond', $complaint instanceof BookingComplaint ? $complaint : abort(404));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'response' => ['required', 'string', 'min:10', 'max:2000', new PlainText],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'response.required' => 'Please write your response.',
            'response.min' => 'Please write at least 10 characters.',
        ];
    }

    public function responseText(): string
    {
        return trim((string) $this->validated('response'));
    }
}
