<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\PreparesSlug;
use App\Models\Experience;
use App\Rules\PlainText;
use App\Rules\SafeUpload;
use App\Services\SiteContentService;
use App\Support\IconNames;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Admin → Website → Home page (10.C.3): the home page's copy, section by section. Every field has a length that fits
 * its place in the design (LIMITS, shown as live counters); the lists have a fixed number of places (four numbers,
 * three tiles, five occasions, four reasons, three steps) because the design is drawn for them. A tile or occasion
 * points at an experience by its slug; leaving it empty hides that place. Photos are optional replacements.
 */
class HomePageRequest extends FormRequest
{
    use PreparesSlug;

    /** field => max characters (lists: "list.field"). */
    public const LIMITS = [
        'hero_badge' => 40, 'hero_title' => 70, 'hero_text' => 240,
        'stats.label' => 22, 'stats.suffix' => 3, 'trusted_by' => 30,
        'experiences_title' => 70, 'experiences_text' => 200,
        'tiles.label' => 20, 'tiles.title' => 28, 'tiles.text' => 90, 'tiles.alt' => 120,
        'occasions_title' => 70, 'occasions_text' => 160, 'occasions.text' => 90,
        'why_title' => 70, 'why_text' => 320, 'why.title' => 28, 'why.text' => 110,
        'steps_title' => 70, 'steps_text' => 160, 'steps.title' => 32, 'steps.text' => 160,
        'cta_badge' => 40, 'cta_title' => 70, 'cta_text' => 180,
    ];

    /** How many places each list has in the design. */
    public const COUNTS = ['stats' => 4, 'tiles' => 3, 'occasions' => 5, 'why' => 4, 'steps' => 3];

    public const TRUSTED_MAX = 10;

    /** Photos: a tile is tall (3:4), an occasion wide (4:3). */
    public const TILE_MIN = [800, 800];

    public const OCCASION_MIN = [1000, 700];

    public function authorize(): bool
    {
        return $this->user()->can('manage-content');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['trusted_by' => $this->lines('trusted_by_text')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $text = fn (string $field, bool $required = true) => [$required ? 'required' : 'nullable', 'string', 'max:'.self::LIMITS[$field], new PlainText];
        $experience = ['nullable', 'string', Rule::in(Experience::query()->pluck('slug')->all())];
        $list = fn (string $name) => ['required', 'array', 'size:'.self::COUNTS[$name]];

        return [
            'hero_badge' => $text('hero_badge'),
            'hero_title' => $text('hero_title'),
            'hero_text' => $text('hero_text'),
            'stats' => $list('stats'),
            'stats.*.value' => ['required', 'integer', 'between:0,999999'],
            'stats.*.suffix' => ['nullable', 'string', 'max:3', 'regex:/^[A-Za-z+%]*$/'],
            'stats.*.label' => $text('stats.label'),
            'trusted_by_text' => ['nullable', 'string', 'max:1000'],
            'trusted_by' => ['array', 'max:'.self::TRUSTED_MAX],
            'trusted_by.*' => $text('trusted_by'),
            'experiences_title' => $text('experiences_title'),
            'experiences_text' => $text('experiences_text'),
            'tiles' => $list('tiles'),
            'tiles.*.experience' => $experience,
            'tiles.*.label' => $text('tiles.label'),
            'tiles.*.title' => $text('tiles.title'),
            'tiles.*.text' => $text('tiles.text'),
            'tiles.*.alt' => $text('tiles.alt'),
            'tiles.*.photo' => ['nullable', SafeUpload::image(null, ...self::TILE_MIN)],
            'occasions_title' => $text('occasions_title'),
            'occasions_text' => $text('occasions_text'),
            'occasions' => $list('occasions'),
            'occasions.*.experience' => $experience,
            'occasions.*.text' => $text('occasions.text'),
            'occasions.*.photo' => ['nullable', SafeUpload::image(null, ...self::OCCASION_MIN)],
            'why_title' => $text('why_title'),
            'why_text' => $text('why_text'),
            'why' => $list('why'),
            'why.*.icon' => ['required', 'string', Rule::in(IconNames::PICKER)],
            'why.*.title' => $text('why.title'),
            'why.*.text' => $text('why.text'),
            'steps_title' => $text('steps_title'),
            'steps_text' => $text('steps_text'),
            'steps' => $list('steps'),
            'steps.*.title' => $text('steps.title'),
            'steps.*.text' => $text('steps.text'),
            'cta_badge' => $text('cta_badge'),
            'cta_title' => $text('cta_title'),
            'cta_text' => $text('cta_text'),
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            // The same experience twice in one list would show the same place twice.
            foreach (['tiles', 'occasions'] as $list) {
                $seen = [];
                foreach ((array) $this->input($list) as $i => $row) {
                    $slug = is_array($row) ? ($row['experience'] ?? null) : null;
                    if (is_string($slug) && $slug !== '' && in_array($slug, $seen, true)) {
                        $validator->errors()->add("{$list}.{$i}.experience", 'This experience is already in another place — pick a different one, or none.');
                    }
                    $seen[] = $slug;
                }
            }
            foreach (['hero_title', 'experiences_title', 'occasions_title', 'why_title', 'steps_title', 'cta_title'] as $field) {
                if (is_string($this->input($field)) && substr_count($this->input($field), '*') % 2 === 1) {
                    $validator->errors()->add($field, 'Put the gold words between two stars, like *on the water*.');
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [
            'trusted_by.max' => 'Up to '.self::TRUSTED_MAX.' names — one a line.',
            'trusted_by.*.max' => 'Keep each name to '.self::LIMITS['trusted_by'].' characters.',
            'stats.*.suffix.regex' => 'Letters, + or % only — e.g. K+.',
        ];
        foreach (self::LIMITS as $field => $max) {
            $key = str_contains($field, '.') ? str_replace('.', '.*.', $field) : $field;
            $messages[$key.'.max'] ??= "Keep it to {$max} characters so it fits its place on the page.";
        }

        return $messages;
    }

    /**
     * The copy to save, keyed like SiteContentService::DEFAULTS['home']. Photos are kept from `$current` here; the
     * controller swaps in the uploaded ones (photos()).
     *
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    public function values(array $current): array
    {
        $v = $this->validated();
        $pick = fn (string $list, array $fields) => array_map(fn (array $row) => array_combine($fields, array_map(fn (string $field) => $row[$field] ?? null, $fields)), array_values($v[$list]));

        // Built in the defaults' key order: a saved list is compared with !== to know whether it changed.
        $tiles = [];
        foreach (array_values($v['tiles']) as $i => $tile) {
            $tiles[] = [
                'experience' => (string) ($tile['experience'] ?? ''), 'label' => $tile['label'], 'title' => $tile['title'], 'text' => $tile['text'],
                'image' => $current['tiles'][$i]['image'] ?? SiteContentService::DEFAULTS['home']['tiles'][$i]['image'], 'alt' => $tile['alt'],
            ];
        }
        $occasions = $pick('occasions', ['experience', 'text']);
        foreach ($occasions as $i => $occasion) {
            $occasions[$i] = ['experience' => (string) ($occasion['experience'] ?? ''), 'text' => $occasion['text'], 'image' => $current['occasions'][$i]['image'] ?? SiteContentService::DEFAULTS['home']['occasions'][$i]['image']];
        }

        return [
            'hero_badge' => $v['hero_badge'], 'hero_title' => $v['hero_title'], 'hero_text' => $v['hero_text'],
            'stats' => array_map(fn (array $stat) => ['value' => (int) $stat['value'], 'suffix' => (string) ($stat['suffix'] ?? ''), 'label' => $stat['label']], array_values($v['stats'])),
            'trusted_by' => array_values($v['trusted_by'] ?? []),
            'experiences_title' => $v['experiences_title'], 'experiences_text' => $v['experiences_text'],
            'tiles' => $tiles,
            'occasions_title' => $v['occasions_title'], 'occasions_text' => $v['occasions_text'],
            'occasions' => $occasions,
            'why_title' => $v['why_title'], 'why_text' => $v['why_text'],
            'why' => $pick('why', ['icon', 'title', 'text']),
            'steps_title' => $v['steps_title'], 'steps_text' => $v['steps_text'],
            'steps' => $pick('steps', ['title', 'text']),
            'cta_badge' => $v['cta_badge'], 'cta_title' => $v['cta_title'], 'cta_text' => $v['cta_text'],
        ];
    }

    /**
     * The uploaded photos: list => [place => file].
     *
     * @return array<string, array<int, UploadedFile>>
     */
    public function photos(): array
    {
        $photos = [];
        foreach (['tiles', 'occasions'] as $list) {
            foreach ((array) $this->file($list, []) as $i => $files) {
                if (($files['photo'] ?? null) instanceof UploadedFile) {
                    $photos[$list][(int) $i] = $files['photo'];
                }
            }
        }

        return $photos;
    }
}
