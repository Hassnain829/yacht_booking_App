<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;
use App\Rules\SafeUpload;
use App\Services\MediaService;
use App\Support\Seo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Admin → Website → Search & sharing (10.D): each public page's title and description for search results, the share
 * photo (at least 1200 × 630, landscape — MediaService crops it to exactly that) and the Google Search Console code
 * (only the code: letters, digits, - and _; the site writes the tag itself).
 */
class SeoRequest extends FormRequest
{
    public const VERIFICATION_MAX = 100;

    public function authorize(): bool
    {
        return $this->user()->can('manage-content');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];
        foreach (array_keys(Seo::PAGES) as $page) {
            $rules["pages.{$page}.title"] = ['required', 'string', 'max:'.Seo::TITLE_MAX, new PlainText];
            $rules["pages.{$page}.description"] = ['required', 'string', 'min:50', 'max:'.Seo::DESCRIPTION_MAX, new PlainText];
        }

        return $rules + [
            'pages' => ['required', 'array'],
            'share_photo' => ['nullable', SafeUpload::image(null, ...MediaService::SHARE_SIZE)],
            'google_verification' => ['nullable', 'string', 'max:'.self::VERIFICATION_MAX, 'regex:/^[A-Za-z0-9_-]+$/'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            // A tall photo would be blown up to fill the wide frame.
            $photo = $this->file('share_photo');
            if ($photo !== null && $photo->isValid() && ! $validator->errors()->has('share_photo')) {
                $size = @getimagesize((string) $photo->getRealPath());
                [$width, $height] = MediaService::SHARE_SIZE;
                if ($size !== false && ($size[0] < $width || $size[1] < $height)) {
                    $validator->errors()->add('share_photo', "Use a wide photo, at least {$width} × {$height} pixels.");
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pages.*.title.max' => 'Keep it to '.Seo::TITLE_MAX.' characters — search results cut longer titles.',
            'pages.*.description.max' => 'Keep it to '.Seo::DESCRIPTION_MAX.' characters — search results cut longer descriptions.',
            'pages.*.description.min' => 'Write at least 50 characters: one or two sentences about the page.',
            'google_verification.regex' => 'Paste only the code — the part inside content="…" (letters, numbers, - and _).',
        ];
    }

    /**
     * The fields to save, keyed like SiteContentService::DEFAULTS['seo'] (the share photo is stored by the controller).
     *
     * @return array<string, string>
     */
    public function values(): array
    {
        $values = [];
        foreach (array_keys(Seo::PAGES) as $page) {
            $values[$page.'_title'] = trim((string) $this->validated("pages.{$page}.title"));
            $values[$page.'_description'] = trim(preg_replace('/\s+/', ' ', (string) $this->validated("pages.{$page}.description")) ?? '');
        }

        return $values + ['google_verification' => (string) ($this->validated('google_verification') ?? '')];
    }
}
