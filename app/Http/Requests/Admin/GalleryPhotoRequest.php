<?php

namespace App\Http\Requests\Admin;

use App\Models\GalleryPhoto;
use App\Rules\PlainText;
use App\Rules\SafeUpload;
use Illuminate\Foundation\Http\FormRequest;

/** Add or edit a photo in the home page's gallery (Admin → Website → Gallery, 10.C.4). A new photo needs its file. */
class GalleryPhotoRequest extends FormRequest
{
    public const ALT_MAX = 120;

    public const CAPTION_MAX = 30;

    /** The first photo fills a large square of the grid. */
    public const IMAGE_MIN = [1200, 800];

    public function authorize(): bool
    {
        $photo = $this->route('photo');

        return $photo instanceof GalleryPhoto
            ? $this->user()->can('update', $photo)
            : $this->user()->can('create', GalleryPhoto::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'image' => [$this->route('photo') instanceof GalleryPhoto ? 'nullable' : 'required', SafeUpload::image(null, ...self::IMAGE_MIN)],
            'alt' => ['required', 'string', 'max:'.self::ALT_MAX, new PlainText],
            'caption' => ['nullable', 'string', 'max:'.self::CAPTION_MAX, new PlainText],
            'is_active' => ['required', 'boolean'],
            'sort' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.required' => 'Choose a photo.',
            'alt.required' => 'Describe the photo for people who can’t see it (and for Google).',
            'alt.max' => 'Keep the description to '.self::ALT_MAX.' characters.',
            'caption.max' => 'Keep the caption to '.self::CAPTION_MAX.' characters — it shows on the photo.',
        ];
    }
}
