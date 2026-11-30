<?php

namespace App\Http\Requests\Listing;

use App\Support\Listing\ListingOptions;
use App\Support\StartTimes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Select the available days and start times" (PLAN 6.3): the default (every day 8 AM – 6 PM) or, per weekday, on /
 * off with a first and last start time on the half-hour grid (5 AM – 10 PM), the first before the last.
 */
class AvailabilityRequest extends ListingStepRequest
{
    /** @return array<string, mixed> */
    protected function stepRules(): array
    {
        $grid = StartTimes::grid();
        $rules = [
            'mode' => ['required', 'string', Rule::in(['default', 'custom'])],
            'days' => ['required_if:mode,custom', 'nullable', 'array:'.implode(',', array_keys(ListingOptions::WEEKDAYS))],
        ];
        foreach (array_keys(ListingOptions::WEEKDAYS) as $day) {
            $rules["days.{$day}"] = ['required_if:mode,custom', 'array:on,start,end'];
            $rules["days.{$day}.on"] = ['required_if:mode,custom', 'boolean'];
            $rules["days.{$day}.start"] = ['required_if:mode,custom', 'string', Rule::in($grid)];
            $rules["days.{$day}.end"] = ['required_if:mode,custom', 'string', Rule::in($grid)];
        }

        return $rules;
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($this->input('mode') !== 'custom' || $validator->errors()->isNotEmpty()) {
                return;
            }
            $days = self::normalize((array) ($validator->getData()['days'] ?? []));
            if (! in_array(true, array_column($days, 'on'), true)) {
                $validator->errors()->add('days', 'Turn on at least one day.');
            }
            foreach ($days as $key => $day) {
                if ($day['on'] && $day['start'] >= $day['end']) {
                    $validator->errors()->add("days.{$key}", 'The last start time must be after the first.');
                }
            }
        }];
    }

    public function mode(): string
    {
        return (string) $this->validated('mode');
    }

    /** @return array<string, array{on: bool, start: string, end: string}> */
    public function days(): array
    {
        return self::normalize((array) ($this->validated('days') ?? []));
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, array{on: bool, start: string, end: string}>
     */
    private static function normalize(array $raw): array
    {
        $days = [];
        foreach (array_keys(ListingOptions::WEEKDAYS) as $key) {
            $day = (array) ($raw[$key] ?? []);
            $days[$key] = ['on' => filter_var($day['on'] ?? false, FILTER_VALIDATE_BOOLEAN), 'start' => (string) ($day['start'] ?? ''), 'end' => (string) ($day['end'] ?? '')];
        }

        return $days;
    }
}
