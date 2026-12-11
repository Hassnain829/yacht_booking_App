<?php

namespace App\Models;

use App\Enums\AddonUnit;
use App\Models\Contracts\Trashable;
use Database\Factories\AddonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An extra on a booking, e.g. champagne (PLAN §6.3). Deleting moves it to the Trash (3.4); old bookings keep a snapshot.
 * The platform's add-ons have no boat; an owner's own add-on (6.5) belongs to one boat, is offered at checkout on that
 * boat only and is paid to the owner (QuoteService).
 */
#[Fillable(['slug', 'name', 'description', 'icon', 'price_cents', 'unit', 'type', 'max_quantity', 'is_active', 'sort'])]
#[Hidden(['id'])]
class Addon extends Model implements Trashable
{
    /** @use HasFactory<AddonFactory> */
    use HasFactory, SoftDeletes;

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort');
    }

    /** The platform's add-ons (not an owner's). @param Builder<self> $query */
    public function scopePlatform(Builder $query): void
    {
        $query->whereNull('boat_id');
    }

    /** The boat an owner's add-on belongs to (null = the platform's). @return BelongsTo<Boat, $this> */
    public function boat(): BelongsTo
    {
        return $this->belongsTo(Boat::class);
    }

    public function isOwners(): bool
    {
        return $this->boat_id !== null;
    }

    public function trashLabel(): string
    {
        return 'add-on';
    }

    public function trashTitle(): string
    {
        return $this->name;
    }

    public function trashBlockers(): array
    {
        return [];
    }

    /** Booking lines that point at this add-on keep it for the records. */
    public function permanentDeleteBlockers(): array
    {
        $lines = BookingItem::query()->where('addon_id', $this->getKey())->count();

        return $lines === 0 ? [] : [trans_choice(
            '{1} 1 booking line is for this add-on and keeps it for the records. Keep it hidden instead.|[2,*] :count booking lines are for this add-on and keep it for the records. Keep it hidden instead.',
            $lines,
        )];
    }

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
            'unit' => AddonUnit::class,
            'is_active' => 'boolean',
        ];
    }
}
