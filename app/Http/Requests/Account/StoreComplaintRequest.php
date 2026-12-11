<?php

namespace App\Http\Requests\Account;

use App\Enums\ComplaintCategory;
use App\Models\Booking;
use App\Models\BookingComplaint;
use App\Rules\PlainText;
use App\Rules\SafeUpload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * "Report a problem" on the trip page (POST /account/trips/{booking}/complaint, PLAN 7.4): what went wrong (a fixed
 * list), what happened (plain text) and up to 5 photos (images only, stored privately). The guest's own trip only
 * (else 404); ComplaintService checks the window and that it's the trip's first report. Never an amount.
 */
class StoreComplaintRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');
        Gate::authorize('complain', $booking instanceof Booking ? $booking : abort(404));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => ['required', 'string', Rule::enum(ComplaintCategory::class)],
            'description' => ['required', 'string', 'min:20', 'max:2000', new PlainText],
            'photos' => ['nullable', 'array', 'max:'.BookingComplaint::MAX_PHOTOS],
            'photos.*' => ['required', SafeUpload::image(minWidth: 0, minHeight: 0)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'category.required' => 'Please choose what went wrong.',
            'category.enum' => 'Please choose what went wrong.',
            'description.required' => 'Please describe what happened.',
            'description.min' => 'Please describe what happened (at least 20 characters).',
            'photos.max' => 'Up to '.BookingComplaint::MAX_PHOTOS.' photos.',
        ];
    }

    public function category(): ComplaintCategory
    {
        return ComplaintCategory::from((string) $this->validated('category'));
    }

    public function description(): string
    {
        return trim((string) $this->validated('description'));
    }

    /** @return list<UploadedFile> */
    public function photos(): array
    {
        return array_values((array) ($this->validated('photos') ?? []));
    }
}
