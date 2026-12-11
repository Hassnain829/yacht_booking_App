<?php

namespace App\Models;

use App\Enums\BoatOwnership;
use App\Enums\BoatStatus;
use App\Enums\BoatType;
use App\Enums\CaptainSource;
use App\Models\Contracts\Trashable;
use Database\Factories\BoatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A boat — the business's own ("house") or an owner's (PLAN §6.2). The public id is `ulid`.
 *
 * NOT fillable (set only by services): ulid, ownership, owner_id, status and the review workflow fields —
 * a request can never make a boat someone else's or publish it (CLAUDE.md security standard).
 */
#[Fillable([
    'slug', 'title', 'short', 'description', 'highlights',
    'type', 'category', 'make', 'model', 'year', 'length_ft', 'registration_no', 'uscg_inspected', 'max_guests',
    'staterooms', 'sleeps', 'beds', 'heads', 'engine_count', 'engine_type', 'engine_model', 'horsepower', 'engine_year',
    'harbor_id', 'location_type', 'marina_name', 'slip_number', 'dock_pier', 'street', 'city', 'state', 'zip', 'country', 'lat', 'lng',
    'cancellation_policy_id', 'rules', 'advance_notice_minutes', 'allow_multiple_bookings', 'buffer_minutes', 'extensions_enabled',
    'renter_operated_allowed', 'captain_source', 'fishing_charter', 'fuel_policy',
    'hourly_rate_cents', 'weekend_multiplier_bp', 'min_hours', 'durations', 'duration_prices', 'weekend_fixed_prices', 'pricing_mode',
    'cleaning_fee_cents', 'captain_rate_cents', 'captain_prices', 'crew_count',
    'badge', 'is_featured', 'sort', 'rating_avg', 'reviews_count',
    'booking_enabled', 'unavailable_reason', 'wizard_step',
])]
#[Hidden(['id'])]
class Boat extends Model implements Trashable
{
    /** @use HasFactory<BoatFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    /** New boats start as house drafts with platform captains (the same defaults as the database). */
    protected $attributes = [
        'ownership' => 'house',
        'status' => 'draft',
        'captain_source' => 'platform',
        'booking_enabled' => true,
        'extensions_enabled' => true,
    ];

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasOne<BoatInsurance, $this> */
    /** The owner's own add-ons for this boat (6.5), offered at its checkout. @return HasMany<Addon, $this> */
    public function addons(): HasMany
    {
        return $this->hasMany(Addon::class)->orderBy('sort')->orderBy('name');
    }

    public function insurance(): HasOne
    {
        return $this->hasOne(BoatInsurance::class);
    }

    /** @return BelongsTo<Harbor, $this> */
    public function harbor(): BelongsTo
    {
        return $this->belongsTo(Harbor::class);
    }

    /** @return BelongsTo<CancellationPolicy, $this> */
    public function cancellationPolicy(): BelongsTo
    {
        return $this->belongsTo(CancellationPolicy::class);
    }

    /** @return BelongsToMany<Amenity, $this> */
    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class)->orderBy('sort');
    }

    /** Experiences this boat offers (the pivot can switch one off for this boat). @return BelongsToMany<Experience, $this> */
    public function experiences(): BelongsToMany
    {
        return $this->belongsToMany(Experience::class)->withPivot(['is_active'])->withTimestamps();
    }

    /**
     * The experience as this boat offers it (with the pivot), or null when the boat
     * doesn't offer it: not attached, switched off on the boat, or hidden. Uses the loaded `experiences` if any.
     */
    public function offering(Experience $experience): ?Experience
    {
        $offered = $this->relationLoaded('experiences')
            ? $this->experiences->firstWhere('id', $experience->getKey())
            : $this->experiences()->whereKey($experience->getKey())->first();

        return $offered instanceof Experience && $offered->is_active && (bool) $offered->pivot->is_active ? $offered : null;
    }

    /** Weekly start times, one row per weekday (4.2). @return HasMany<BoatAvailabilityRule, $this> */
    public function availabilityRules(): HasMany
    {
        return $this->hasMany(BoatAvailabilityRule::class)->orderBy('weekday');
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return HasMany<BoatBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(BoatBlock::class);
    }

    /** Gallery, in order (the first one is the cover). @return MorphMany<Media, $this> */
    public function photos(): MorphMany
    {
        return $this->morphMany(Media::class, 'model')->where('collection', 'photos')->orderBy('sort')->orderBy('id');
    }

    /** Photos an owner added to a live boat, waiting for the team (D25; never on the site). @return MorphMany<Media, $this> */
    public function pendingPhotos(): MorphMany
    {
        return $this->morphMany(Media::class, 'model')->where('collection', 'photos_pending')->orderBy('sort')->orderBy('id');
    }

    /** Shown on the public site. @param Builder<self> $query */
    public function scopeListed(Builder $query): void
    {
        $query->where('status', BoatStatus::Published);
    }

    /** Shown and bookable (no "Unavailable" tag). @param Builder<self> $query */
    public function scopeBookable(Builder $query): void
    {
        $query->where('status', BoatStatus::Published)->where('booking_enabled', true);
    }

    public function isHouse(): bool
    {
        return $this->ownership === BoatOwnership::House;
    }

    public function isBookable(): bool
    {
        return $this->status === BoatStatus::Published && $this->booking_enabled;
    }

    /** The first photo (load `photos` first to avoid a query per boat in lists). */
    public function cover(): ?Media
    {
        return $this->photos->first();
    }

    public function trashLabel(): string
    {
        return 'boat';
    }

    public function trashTitle(): string
    {
        return $this->title;
    }

    /** Upcoming trips (confirmed, or a hold / request still open) must be cancelled or moved first. */
    public function trashBlockers(): array
    {
        $upcoming = $this->bookings()->takingTime()->where('ends_at', '>', now())->count();

        return $upcoming === 0 ? [] : [trans_choice(
            '{1} 1 upcoming trip is booked on this boat. Cancel or move it first, or switch off "Bookable" instead.|[2,*] :count upcoming trips are booked on this boat. Cancel or move them first, or switch off "Bookable" instead.',
            $upcoming,
        )];
    }

    /** Every booking is a financial record that is kept (PLAN §8.5), so a boat with bookings is never deleted. */
    public function permanentDeleteBlockers(): array
    {
        $bookings = $this->bookings()->count();

        return $bookings === 0 ? [] : [trans_choice(
            '{1} 1 booking belongs to this boat and is kept for the records.|[2,*] :count bookings belong to this boat and are kept for the records.',
            $bookings,
        )];
    }

    /** Photos are `media` rows (TrashService deletes them); opening hours, blocks and pivots cascade in the database. */
    public function ownFiles(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ownership' => BoatOwnership::class,
            'status' => BoatStatus::class,
            'type' => BoatType::class,
            'captain_source' => CaptainSource::class,
            'booking_enabled' => 'boolean',
            'extensions_enabled' => 'boolean', // the admin's "Allow trip extensions" switch (PLAN R17)
            'uscg_inspected' => 'boolean',
            'allow_multiple_bookings' => 'boolean',
            'renter_operated_allowed' => 'boolean',
            'fishing_charter' => 'boolean',
            'is_featured' => 'boolean',
            'rules' => 'array',
            'highlights' => 'array', // the boat's own selling points, shown on its page (3.7)
            'durations' => 'array',
            'duration_prices' => 'array',
            'captain_prices' => 'array', // the owner's captain: a price per trip length (6.5)
            'weekend_fixed_prices' => 'boolean', // the weekend rate applies to the fixed prices too (4.2)
            'pending_changes' => 'array', // a live boat's edits waiting for the team (6.6), step → its saved values
            'changes_submitted_at' => 'datetime',
            'lat' => 'decimal:6',
            'lng' => 'decimal:6',
            'rating_avg' => 'decimal:2',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }
}
