<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\CaptainApplicationStatus;
use App\Enums\LicenseType;
use App\Enums\UserStatus;
use App\Models\Contracts\Trashable;
use Carbon\CarbonInterface;
use Database\Factories\CaptainFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * A captain (PLAN §6.4). The license number is encrypted in the database; it and the internal pay rate are
 * hidden from arrays / JSON. Assignments are emailed to `email` (never with customer personal data).
 *
 * Since 8.1 (D19) a captain may have a login (`user_id`, role `captain`) and an application status. The account
 * columns, license changes waiting for review and alerts are set only by CaptainAccountService (never fillable).
 */
#[Fillable([
    'name', 'slug', 'photo_path', 'bio', 'email', 'phone',
    'license_type', 'license_number', 'license_expires_on', 'max_passengers_licensed',
    'years_experience', 'languages', 'pay_rate_cents', 'is_active', 'is_public', 'sort',
])]
#[Hidden(['id', 'user_id', 'license_number', 'pay_rate_cents', 'license_changes'])]
class Captain extends Model implements Trashable
{
    /** @use HasFactory<CaptainFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    /** The same default as the database: a profile the team makes is approved; applications set `pending`. */
    protected $attributes = [
        'application_status' => 'approved',
    ];

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort')->orderBy('name');
    }

    /** The captain's login (8.1); null for a profile the team made and hasn't invited yet. @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Days off (8.1). @return HasMany<CaptainUnavailability, $this> */
    public function unavailability(): HasMany
    {
        return $this->hasMany(CaptainUnavailability::class)->orderBy('starts_at');
    }

    /** @return HasMany<CaptainTripOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(CaptainTripOffer::class);
    }

    /** Trips this captain is down for. @return HasMany<Booking, $this> */
    public function trips(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function isApproved(): bool
    {
        return $this->application_status === CaptainApplicationStatus::Approved;
    }

    /** Approved, switched on, not in the Trash, with an active login — the first eligibility check (§7.8). */
    public function canWork(): bool
    {
        return $this->isApproved() && $this->is_active && ! $this->trashed()
            && $this->user !== null && ! $this->user->trashed() && $this->user->status === UserStatus::Active;
    }

    /** The account line on the admin screens: no login yet, invited, waiting, approved or not approved. */
    public function accountLabel(): string
    {
        return match (true) {
            $this->user_id === null && $this->invited_at !== null => 'Invited '.$this->invited_at->timezone(config('app.display_timezone'))->format('M j'),
            $this->user_id === null => 'No login yet',
            default => $this->application_status->label(),
        };
    }

    /** License documents on the private disk (opened through /files/{uuid}). @return MorphMany<Media, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Media::class, 'model')->where('collection', 'license')->orderBy('sort')->orderBy('id');
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path === null ? null : Storage::disk('public')->url($this->photo_path);
    }

    /** "AS" for "Capt. Amy Santiago" (a leading "Capt." / "Captain" is skipped). */
    public function initials(): string
    {
        $name = (string) preg_replace('/^capt(ain)?\.?\s+/i', '', trim($this->name));

        return collect(preg_split('/\s+/', $name) ?: [])->filter()->take(2)->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    }

    /** "•••• 1902" — the admin screens never show the whole license number. */
    public function maskedLicense(): ?string
    {
        return blank($this->license_number) ? null : '•••• '.mb_substr((string) $this->license_number, -4);
    }

    public function licenseExpired(): bool
    {
        return $this->license_expires_on !== null && $this->license_expires_on->endOfDay()->isPast();
    }

    public function licenseExpiresSoon(int $days = 30): bool
    {
        return $this->license_expires_on !== null && ! $this->licenseExpired() && $this->license_expires_on->lte(now()->addDays($days));
    }

    public function trashLabel(): string
    {
        return 'captain';
    }

    public function trashTitle(): string
    {
        return $this->name;
    }

    /** Upcoming trips this captain is down for: give them to another captain first. */
    public function trashBlockers(): array
    {
        $upcoming = Booking::query()->where('captain_id', $this->getKey())->where('status', BookingStatus::Confirmed)->where('ends_at', '>', now())->count();

        return $upcoming === 0 ? [] : [trans_choice(
            '{1} 1 upcoming trip has this captain. Assign another captain first.|[2,*] :count upcoming trips have this captain. Assign other captains first.',
            $upcoming,
        )];
    }

    /** Trips this captain drove or is down for are kept for the books (pay records follow in Phase 8). */
    public function permanentDeleteBlockers(): array
    {
        $trips = Booking::query()->where('captain_id', $this->getKey())->count();

        return $trips === 0 ? [] : [trans_choice(
            '{1} 1 trip has this captain and keeps the profile for the records.|[2,*] :count trips have this captain and keep the profile for the records.',
            $trips,
        )];
    }

    /** The photo (public disk); license documents are `media` rows, deleted by TrashService. */
    public function ownFiles(): array
    {
        return $this->photo_path === null ? [] : ['public' => [$this->photo_path]];
    }

    /** Licensed for this many guests, with a license valid on the trip day (PLAN §7.8). */
    public function canTake(int $guests, CarbonInterface $tripDay): bool
    {
        return $guests <= $this->max_passengers_licensed
            && ($this->license_expires_on === null || $this->license_expires_on->endOfDay()->gte($tripDay));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'license_type' => LicenseType::class,
            'license_number' => 'encrypted',
            'license_expires_on' => 'date',
            'languages' => 'array',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'application_status' => CaptainApplicationStatus::class,
            'approved_at' => 'immutable_datetime',
            'invited_at' => 'immutable_datetime',
            'license_changes' => 'encrypted:array',
            'license_changes_at' => 'immutable_datetime',
        ];
    }
}
