<?php

namespace App\Http\Requests\Admin;

use App\Rules\PlainText;
use App\Services\SettingsService;
use App\Support\Money;
use Illuminate\Validation\Validator;

/**
 * Admin → Settings (PLAN 3.4.5). The admin types percents, dollars, hours and minutes; values() turns them into
 * the stored units (basis points, cents). Saving needs a reason and the password (§8.2 rule 15), shown in the
 * form itself, so errors use the default bag.
 */
class SettingsRequest extends SensitiveActionRequest
{
    public const GRATUITY_CHOICES = [0, 10, 15, 18, 20, 25];

    protected $errorBag = 'default';

    public function authorize(): bool
    {
        return $this->user()->can('manage-settings');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'tax_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,25'],
            'weekend_markup' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'hold_minutes' => ['required', 'integer', 'between:5,60'],
            'gratuity_options' => ['required', 'array', 'min:1', 'max:'.count(self::GRATUITY_CHOICES)],
            'gratuity_options.*' => ['integer', 'distinct', 'in:'.implode(',', self::GRATUITY_CHOICES)],
            'default_gratuity' => ['required', 'integer', 'in_array:gratuity_options.*'],
            'commission' => ['required', 'numeric', 'decimal:0,2', 'between:0,50'],
            'payout_delay_hours' => ['required', 'integer', 'between:0,720'],
            'complaint_window_hours' => ['required', 'integer', 'between:0,720'],
            'min_withdrawal' => ['required', 'numeric', 'decimal:0,2', 'between:0,10000'],
            'captain_offer_hours' => ['required', 'integer', 'between:1,168'],
            'captain_release_hours' => ['required', 'integer', 'between:0,336'],
            'captain_ack_reminder_hours' => ['required', 'integer', 'between:1,72'],
            'captain_turnaround_minutes' => ['required', 'integer', 'between:0,240'],
            'extension_cutoff_minutes' => ['required', 'integer', 'between:0,120'],
            'extension_hold_minutes' => ['required', 'integer', 'between:5,30'],
            'extension_max_trip_hours' => ['required', 'integer', 'between:2,24'],
            'business_name' => ['required', 'string', 'max:80', new PlainText],
            'business_email' => ['required', 'string', 'max:254', 'email:rfc,strict'],
            'business_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+().\-\s]{7,30}$/'],
            'business_office' => ['nullable', 'string', 'max:160', new PlainText],
            'business_hours' => ['nullable', 'string', 'max:80', new PlainText],
            'business_tagline' => ['nullable', 'string', 'max:255', new PlainText],
            // 10.C.1: shown on the website — the Contact page's "Open now" and the footer's social buttons.
            'business_opens' => ['sometimes', 'required', 'date_format:H:i'],
            'business_closes' => ['sometimes', 'required', 'date_format:H:i'],
            'social_instagram' => ['nullable', 'string', 'max:255', 'regex:'.self::socialPattern('instagram\.com')],
            'social_facebook' => ['nullable', 'string', 'max:255', 'regex:'.self::socialPattern('facebook\.com')],
            'social_youtube' => ['nullable', 'string', 'max:255', 'regex:'.self::socialPattern('youtube\.com')],
        ];
    }

    /** A link to the network's own site only (https, its domain, a plain path): never another site behind the icon. */
    private static function socialPattern(string $domain): string
    {
        return '/^https:\/\/(www\.)?'.$domain.'\/[A-Za-z0-9._@\-\/]{1,200}$/';
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $opens = $this->input('business_opens');
            $closes = $this->input('business_closes');
            $opens = is_string($opens) ? $opens : (string) app(SettingsService::class)->get('business_opens');
            $closes = is_string($closes) ? $closes : (string) app(SettingsService::class)->get('business_closes');
            if (! $validator->errors()->hasAny(['business_opens', 'business_closes']) && $closes <= $opens) {
                $validator->errors()->add('business_closes', 'Closing time must be after the opening time.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return parent::messages() + [
            'default_gratuity.in_array' => 'The default tip must be one of the options you ticked.',
            'business_phone.regex' => 'Use digits, spaces and + ( ) - only.',
            'business_opens.date_format' => 'Pick a time, e.g. 08:00.',
            'business_closes.date_format' => 'Pick a time, e.g. 21:00.',
            'social_instagram.regex' => 'Paste your Instagram page link, starting with https://instagram.com/ or https://www.instagram.com/.',
            'social_facebook.regex' => 'Paste your Facebook page link, starting with https://facebook.com/ or https://www.facebook.com/.',
            'social_youtube.regex' => 'Paste your YouTube channel link, starting with https://youtube.com/ or https://www.youtube.com/.',
        ];
    }

    /**
     * The settings in their stored units, keyed like SettingsService::DEFAULTS.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $v = fn (string $key) => $this->validated($key);
        $options = array_map('intval', $v('gratuity_options'));
        sort($options);

        return [
            'tax_rate_bp' => Money::toBasisPoints($v('tax_rate')),
            'weekend_multiplier_bp' => 10000 + (int) Money::toBasisPoints($v('weekend_markup')),
            'hold_minutes' => (int) $v('hold_minutes'),
            'gratuity_options' => $options,
            'default_gratuity' => (int) $v('default_gratuity'),
            'commission_bp' => Money::toBasisPoints($v('commission')),
            'payout_delay_hours' => (int) $v('payout_delay_hours'),
            'complaint_window_hours' => (int) $v('complaint_window_hours'),
            'min_withdrawal_cents' => Money::toCents($v('min_withdrawal')),
            'captain_offer_hours' => (int) $v('captain_offer_hours'),
            'captain_release_hours' => (int) $v('captain_release_hours'),
            'captain_ack_reminder_hours' => (int) $v('captain_ack_reminder_hours'),
            'captain_turnaround_minutes' => (int) $v('captain_turnaround_minutes'),
            'extension_cutoff_minutes' => (int) $v('extension_cutoff_minutes'),
            'extension_hold_minutes' => (int) $v('extension_hold_minutes'),
            'extension_max_trip_hours' => (int) $v('extension_max_trip_hours'),
            'business_name' => (string) $v('business_name'),
            'business_email' => strtolower((string) $v('business_email')),
            'business_phone' => (string) $v('business_phone'),
            'business_office' => (string) ($v('business_office') ?? ''),
            'business_hours' => (string) ($v('business_hours') ?? ''),
            'business_tagline' => (string) ($v('business_tagline') ?? ''),
        ] + $this->websiteDetails();
    }

    /**
     * 10.C.1: the opening times and social links, only when the form sent them (a field the form didn't send is
     * left as it is — never cleared by accident).
     *
     * @return array<string, string>
     */
    private function websiteDetails(): array
    {
        $keys = ['business_opens', 'business_closes', 'social_instagram', 'social_facebook', 'social_youtube'];

        return collect($keys)->filter(fn (string $key) => $this->has($key))
            ->mapWithKeys(fn (string $key) => [$key => (string) ($this->validated($key) ?? '')])->all();
    }
}
