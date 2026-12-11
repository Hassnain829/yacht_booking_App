<?php

namespace App\Http\Requests\Owner;

use App\Rules\PlainText;
use Carbon\CarbonImmutable;

/** Block a day on the owner's calendar (PLAN 6.5): a date from today up to two years out, and an optional reason. */
class BoatDayRequest extends ManageBoatRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $today = CarbonImmutable::now(config('app.display_timezone'))->toDateString();

        return [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before:'.CarbonImmutable::parse($today)->addYears(2)->toDateString()],
            'reason' => ['nullable', 'string', 'max:60', new PlainText],
        ];
    }

    public function day(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', (string) $this->validated('date'), config('app.display_timezone'))->startOfDay();
    }

    public function reason(): ?string
    {
        $reason = trim((string) $this->validated('reason'));

        return $reason === '' ? null : $reason;
    }
}
