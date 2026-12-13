<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\CaptainAssignedVia;
use App\Enums\CaptainOfferStatus;
use App\Enums\CaptainSource;
use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A trip on a boat (PLAN §6.5). URLs use the `ulid`; people quote the `reference` (CYB-7K3P9Q). Times in UTC.
 *
 * Only the customer's own words are fillable. The boat, the customer, the status, the money and the snapshots
 * are set by the booking services (forceFill) — never from a request (CLAUDE.md security standard).
 */
#[Fillable(['occasion', 'customer_notes', 'contact_first_name', 'contact_last_name', 'contact_email', 'contact_phone', 'heard_from'])]
#[Hidden(['id', 'customer_id', 'boat_id', 'experience_id', 'captain_id', 'promo_code_id', 'hold_key'])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory, HasUlids;

    /** No 0/O, 1/I/L: easy to read out on the phone. */
    private const REFERENCE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** A new unused reference, e.g. CYB-7K3P9Q. */
    public static function newReference(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
            }
            $reference = 'CYB-'.$code;
        } while (self::query()->where('reference', $reference)->exists());

        return $reference;
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /** @return BelongsTo<Boat, $this> */
    public function boat(): BelongsTo
    {
        return $this->belongsTo(Boat::class)->withTrashed();
    }

    /** @return BelongsTo<Experience, $this> */
    public function experience(): BelongsTo
    {
        return $this->belongsTo(Experience::class)->withTrashed();
    }

    /** @return BelongsTo<Captain, $this> */
    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class)->withTrashed();
    }

    /** @return HasMany<BookingItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(BookingItem::class)->orderBy('sort');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('id');
    }

    /** What the trip earned its owner (and, from Phase 8, its captain): the ledger (7.2). @return HasMany<LedgerEntry, $this> */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class)->orderBy('id');
    }

    /** The guest's problem report about the trip (7.4; one per trip). @return HasOne<BookingComplaint, $this> */
    public function complaint(): HasOne
    {
        return $this->hasOne(BookingComplaint::class);
    }

    /** @return HasMany<Dispute, $this> */
    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class)->orderBy('id');
    }

    /** @return BelongsTo<PromoCode, $this> */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class)->withTrashed();
    }

    /** A hold that hasn't run out yet: the guest can still pay for it. */
    public function isPayable(?CarbonImmutable $now = null): bool
    {
        return $this->status === BookingStatus::Hold && $this->takesTime($now);
    }

    /** Trip offers sent to captains (8.2), newest first. @return HasMany<CaptainTripOffer, $this> */
    public function captainOffers(): HasMany
    {
        return $this->hasMany(CaptainTripOffer::class)->orderByDesc('id');
    }

    /**
     * Trips that still need one of our captains (§7.8): confirmed, ahead, no captain yet, and not driven by the
     * boat's owner (`captain_source`, kept from the price snapshot).
     *
     * @param  Builder<self>  $query
     */
    public function scopeNeedsCaptain(Builder $query, ?CarbonImmutable $now = null): void
    {
        $query->where('status', BookingStatus::Confirmed)->whereNull('captain_id')
            ->where('captain_source', CaptainSource::Platform)->where('starts_at', '>', $now ?? CarbonImmutable::now());
    }

    /**
     * 8.3: trips that need a captain whose offers all ran out (no offer open any more) — the admin's action list.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCaptainOffersExpired(Builder $query, ?CarbonImmutable $now = null): void
    {
        $query->needsCaptain($now)
            ->whereHas('captainOffers', fn (Builder $offers) => $offers->where('status', CaptainOfferStatus::Expired))
            ->whereDoesntHave('captainOffers', fn (Builder $offers) => $offers->where('status', CaptainOfferStatus::Offered));
    }

    /**
     * 8.3: trips the team gave a captain directly that the captain hasn't acknowledged yet (still ahead).
     *
     * @param  Builder<self>  $query
     */
    public function scopeCaptainNotAcknowledged(Builder $query, ?CarbonImmutable $now = null): void
    {
        $query->where('status', BookingStatus::Confirmed)->whereNotNull('captain_id')->whereNull('captain_acknowledged_at')
            ->where('captain_assigned_via', CaptainAssignedVia::Direct)->where('starts_at', '>', $now ?? CarbonImmutable::now());
    }

    public function needsCaptain(?CarbonImmutable $now = null): bool
    {
        return $this->status === BookingStatus::Confirmed && $this->captain_id === null
            && $this->captain_source === CaptainSource::Platform && $this->starts_at->greaterThan($now ?? CarbonImmutable::now());
    }

    /** @return HasMany<BookingExtension, $this> */
    public function extensions(): HasMany
    {
        return $this->hasMany(BookingExtension::class)->orderBy('id');
    }

    /** @return HasMany<BookingStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->orderBy('id');
    }

    /**
     * Bookings that take the boat's time now: confirmed or past trips, and holds that haven't run out.
     * Cancelled and expired ones free it.
     *
     * @param  Builder<self>  $query
     */
    public function scopeTakingTime(Builder $query, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        $expiring = array_map(fn (BookingStatus $s) => $s->value, array_filter(BookingStatus::takingTime(), fn (BookingStatus $s) => $s->expires()));
        $lasting = array_map(fn (BookingStatus $s) => $s->value, array_filter(BookingStatus::takingTime(), fn (BookingStatus $s) => ! $s->expires()));

        $query->where(fn (Builder $q) => $q
            ->whereIn('status', $lasting)
            ->orWhere(fn (Builder $open) => $open->whereIn('status', $expiring)
                ->where(fn (Builder $time) => $time->whereNull('hold_expires_at')->orWhere('hold_expires_at', '>', $now))));
    }

    public function takesTime(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return in_array($this->status, BookingStatus::takingTime(), true)
            && (! $this->status->expires() || $this->hold_expires_at === null || $this->hold_expires_at->greaterThan($now));
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'payment_status' => PaymentStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'hours' => 'integer',
            'guests' => 'integer',
            'hold_expires_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'captain_assigned_at' => 'immutable_datetime',
            'captain_notified_at' => 'immutable_datetime',
            'captain_acknowledged_at' => 'immutable_datetime',
            'captain_ack_reminded_at' => 'immutable_datetime',
            'captain_pay_cents' => 'integer',
            'captain_reminded_at' => 'immutable_datetime',
            'guest_reminded_at' => 'immutable_datetime',
            'captain_source' => CaptainSource::class,
            'captain_assigned_via' => CaptainAssignedVia::class,
            'subtotal_cents' => 'integer',
            'discount_cents' => 'integer',
            'tax_cents' => 'integer',
            'gratuity_bp' => 'integer',
            'gratuity_cents' => 'integer',
            'total_cents' => 'integer',
            'amount_paid_cents' => 'integer',
            'amount_refunded_cents' => 'integer',
            'policy_snapshot' => 'array',
            'pricing_snapshot' => 'array',
        ];
    }
}
