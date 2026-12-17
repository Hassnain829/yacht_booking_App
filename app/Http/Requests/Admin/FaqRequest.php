<?php

namespace App\Http\Requests\Admin;

use App\Models\Faq;
use App\Rules\PlainText;
use Illuminate\Foundation\Http\FormRequest;

/** Add or edit a question (Admin → Website → FAQs, 10.C.2), shown on the home page and / or the Contact page. */
class FaqRequest extends FormRequest
{
    /** Limits that keep the home FAQ and the Contact page's answer cards readable. */
    public const QUESTION_MAX = 120;

    public const ANSWER_MAX = 600;

    public function authorize(): bool
    {
        $faq = $this->route('faq');

        return $faq instanceof Faq
            ? $this->user()->can('update', $faq)
            : $this->user()->can('create', Faq::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:5', 'max:'.self::QUESTION_MAX, new PlainText],
            'answer' => ['required', 'string', 'min:10', 'max:'.self::ANSWER_MAX, new PlainText],
            'on_home' => ['required', 'boolean'],
            'on_contact' => ['required', 'boolean'],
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
            'question.max' => 'Keep the question to '.self::QUESTION_MAX.' characters — one line in the list.',
            'answer.max' => 'Keep the answer to '.self::ANSWER_MAX.' characters — a few sentences; link to a page for more.',
        ];
    }
}
