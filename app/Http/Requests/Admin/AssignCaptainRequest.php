<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Give a trip to one captain directly (8.2): a captain outside the Trash; CaptainOfferService checks eligibility. */
class AssignCaptainRequest extends FormRequest
{
    protected $errorBag = 'captains';

    public function authorize(): bool
    {
        return $this->user()->can('assign-captains');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['captain' => ['required', 'string', 'size:26', Rule::exists('captains', 'ulid')->whereNull('deleted_at')]];
    }
}
