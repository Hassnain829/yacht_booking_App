<?php

namespace App\Http\Requests\Owner;

use App\Support\Listing\ListingOptions;
use App\Support\StartTimes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Availability in Manage a boat (PLAN 6.5): each weekday on / off with its first and last start time (the half-hour
 * grid), the advance notice and whether the boat takes several trips a day (with the time between them).
 */
class AvailabilitySettingsRequest extends ManageBoatRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $grid = StartTimes::grid();
        $rules = [
            'days' => ['required', 'array:'.implode(',', array_keys(ListingOptions::WEEKDAYS))],
            'advance_notice' => ['required', 'string', Rule::in(ListingOptions::keys('advance_notice'))],
            'allow' => ['required', 'string', Rule::in(['yes', 'no'])],
            'buffer' => ['nullable', 'required_if:allow,yes', 'string', Rule::in(ListingOptions::keys('buffers'))],
        ];
        foreach (array_keys(ListingOptions::WEEKDAYS) as $day) {
            $rules["days.{$day}"] = ['required', 'array:on,start,end'];
            $rules["days.{$day}.on"] = ['nullable', 'boolean'];
            $rules["days.{$day}.start"] = ['required', 'string', Rule::in($grid)];
            $rules["days.{$day}.end"] = ['required', 'string', Rule::in($grid)];
        }

        return $rules;
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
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

    /** @return array<string, array{on: bool, start: string, end: string}> */
    public function days(): array
    {
        return self::normalize((array) $this->validated('days'));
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
