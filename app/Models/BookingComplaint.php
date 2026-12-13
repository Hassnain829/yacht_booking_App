<?php

namespace App\Models;

use App\Enums\ComplaintCategory;
use App\Enums\ComplaintResolution;
use App\Enums\ComplaintStatus;
use Database\Factories\BookingComplaintFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A guest's problem report about a trip (PLAN §7.6, 7.4). Written and decided only by ComplaintService (forceFill),
 * never mass-assigned. Its photos are private files (served through FileController + MediaPolicy).
 */
#[Hidden(['id', 'booking_id', 'customer_id', 'boat_id', 'owner_id', 'refund_id', 'resolved_by', 'held_entries'])]
class BookingComplaint extends Model
{
    /** @use HasFactory<BookingComplaintFactory> */
    use HasFactory, HasUlids;

    public const PHOTOS = 'photos';

    public const MAX_PHOTOS = 5;

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    /** @return BelongsTo<Boat, $this> */
    public function boat(): BelongsTo
    {
        return $this->belongsTo(Boat::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> the boat's owner when the report came in (null for a house boat) */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    /** @return BelongsTo<Refund, $this> */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    /** @return BelongsTo<User, $this> */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by')->withTrashed();
    }

    /** @return MorphMany<Media, $this> */
    public function photos(): MorphMany
    {
        return $this->morphMany(Media::class, 'model')->where('collection', self::PHOTOS)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<LedgerEntry, $this> the deduction it caused */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'complaint_id');
    }

    public function isOpen(): bool
    {
        return $this->status === ComplaintStatus::Open;
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'category' => ComplaintCategory::class,
            'status' => ComplaintStatus::class,
            'resolution' => ComplaintResolution::class,
            'deduction_cents' => 'integer',
            'captain_deduction_cents' => 'integer',
            'held_entries' => 'array',
            'owner_responded_at' => 'immutable_datetime',
            'opened_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
