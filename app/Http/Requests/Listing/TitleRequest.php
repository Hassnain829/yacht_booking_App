<?php

namespace App\Http\Requests\Listing;

use App\Rules\PlainText;

/** "Your boat listing": the title (70 characters at most, like Boatsetter) and the description (PLAN 6.2). */
class TitleRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:'.config('listing.rules_engine.title_max'), new PlainText],
            'description' => ['required', 'string', 'max:'.config('listing.rules_engine.description_max'), new PlainText],
        ];
    }

    public function title(): string
    {
        return (string) $this->text('title');
    }

    public function description(): string
    {
        return (string) $this->text('description');
    }
}
