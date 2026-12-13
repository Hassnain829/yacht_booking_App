<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Send (or send again) a captain's invite (8.1). Nothing comes from the request: the email is the profile's. */
class InviteCaptainRequest extends FormRequest
{
    protected $errorBag = 'invite';

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('captain'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
