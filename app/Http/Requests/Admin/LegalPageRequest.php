<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Admin → Website → Legal pages (10.C.5): a page's heading, the line under it and its text (simple Markdown, no HTML),
 * for Save changes and for Preview (which saves nothing). The heading and intro fit the page's photo header; the
 * text is long-form. `base` = the version the form was opened on (LegalPageService refuses to overwrite a newer one
 * unseen); `new_date` = move "Last updated" to today.
 */
class LegalPageRequest extends FormRequest
{
    public const HEADING_MAX = 40;

    public const INTRO_MAX = 160;

    public const BODY_MAX = 30000;

    public function authorize(): bool
    {
        return $this->user()->can('manage-content');
    }

    protected function prepareForValidation(): void
    {
        // Browsers send a textarea's lines as \r\n: store \n, so an unchanged text compares equal.
        if (is_string($this->input('body'))) {
            $this->merge(['body' => rtrim(str_replace(["\r\n", "\r"], "\n", $this->input('body')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'heading' => ['required', 'string', 'max:'.self::HEADING_MAX, new PlainText],
            'intro' => ['required', 'string', 'max:'.self::INTRO_MAX, new PlainText],
            'body' => ['required', 'string', 'min:20', 'max:'.self::BODY_MAX, new PlainText('HTML isn’t used here — use the formatting shown beside the text (## for a section, **bold**, - for a list).')],
            'new_date' => ['sometimes', 'boolean'],
            'base' => ['nullable', 'string', 'ulid'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $heading = $this->input('heading');
            if (is_string($heading) && substr_count($heading, '*') % 2 === 1) {
                $validator->errors()->add('heading', 'Put the gold words between two stars, like Terms of *Service*.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'heading.max' => 'Keep it to '.self::HEADING_MAX.' characters so it fits the top of the page.',
            'intro.max' => 'Keep it to '.self::INTRO_MAX.' characters so it fits the top of the page.',
            'body.max' => 'The text can be up to '.number_format(self::BODY_MAX).' characters.',
            'body.min' => 'The page needs its text.',
        ];
    }

    /**
     * @return array{heading: string, intro: string, body: string}
     */
    public function content(): array
    {
        $data = $this->validated();

        return ['heading' => trim($data['heading']), 'intro' => trim($data['intro']), 'body' => $data['body']];
    }
}
