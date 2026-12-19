<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Admin → Website → Pages (10.C.4): the About page's copy and the Experiences and Contact pages' titles and intro
 * lines. Lengths fit their places in the design (live counters on the form). The About story may say "{harbors}"
 * where the live harbor count goes ("four Chicago harbors").
 */
class PageCopyRequest extends FormRequest
{
    /** page => field => max characters (lists: "list.field"). */
    public const LIMITS = [
        'about' => [
            'hero_title' => 60, 'hero_text' => 200, 'story_title' => 80, 'story_1' => 600, 'story_2' => 600,
            'promises_title' => 60, 'promises_text' => 160, 'promises.title' => 30, 'promises.text' => 160,
            'cta_badge' => 40, 'cta_title' => 60, 'cta_text' => 180,
        ],
        'experiences' => ['hero_title' => 50, 'hero_text' => 280],
        'contact' => ['hero_title' => 60, 'hero_text' => 200],
    ];

    public const PAGES = ['about' => 'About page', 'experiences' => 'Experiences page', 'contact' => 'Contact page'];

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
        foreach (self::LIMITS as $page => $fields) {
            foreach ($fields as $field => $max) {
                $key = str_contains($field, '.') ? $page.'.'.str_replace('.', '.*.', $field) : $page.'.'.$field;
                $rules[$key] = [$field === 'story_2' ? 'nullable' : 'required', 'string', 'max:'.$max, new PlainText];
            }
        }

        return $rules + [
            'about.since_year' => ['required', 'integer', 'between:1950,'.now()->year],
            'about.promises' => ['required', 'array', 'size:3'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (['about.hero_title', 'about.story_title', 'about.promises_title', 'about.cta_title', 'experiences.hero_title', 'contact.hero_title'] as $field) {
                $value = $this->input($field);
                if (is_string($value) && substr_count($value, '*') % 2 === 1) {
                    $validator->errors()->add($field, 'Put the gold words between two stars, like *at your service*.');
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = ['about.since_year.between' => 'A year between 1950 and this year.'];
        foreach (self::LIMITS as $page => $fields) {
            foreach ($fields as $field => $max) {
                $key = $page.'.'.(str_contains($field, '.') ? str_replace('.', '.*.', $field) : $field);
                $messages[$key.'.max'] = "Keep it to {$max} characters so it fits its place on the page.";
            }
        }

        return $messages;
    }

    /**
     * Each page's copy, keyed like SiteContentService::DEFAULTS.
     *
     * @return array<string, array<string, mixed>>
     */
    public function values(): array
    {
        $about = $this->validated('about');

        return [
            'about' => [
                'hero_title' => $about['hero_title'], 'hero_text' => $about['hero_text'],
                'story_title' => $about['story_title'], 'story_1' => $about['story_1'], 'story_2' => (string) ($about['story_2'] ?? ''),
                'since_year' => (int) $about['since_year'],
                'promises_title' => $about['promises_title'], 'promises_text' => $about['promises_text'],
                'promises' => array_map(fn (array $promise) => ['title' => $promise['title'], 'text' => $promise['text']], array_values($about['promises'])),
                'cta_badge' => $about['cta_badge'], 'cta_title' => $about['cta_title'], 'cta_text' => $about['cta_text'],
            ],
            'experiences' => ['hero_title' => $this->validated('experiences.hero_title'), 'hero_text' => $this->validated('experiences.hero_text')],
            'contact' => ['hero_title' => $this->validated('contact.hero_title'), 'hero_text' => $this->validated('contact.hero_text')],
        ];
    }
}
