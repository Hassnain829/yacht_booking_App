<?php

namespace App\Models;

use App\Enums\ContactStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A message from the contact form (PLAN §6.7, 9.1). Written only by ContactService (nothing is fillable).
 *
 * @property ContactStatus $status
 * @property ?CarbonImmutable $preferred_date
 */
#[Fillable([])]
#[Hidden(['id', 'experience_id', 'ip', 'user_agent'])]
class ContactMessage extends Model
{
    use HasFactory, HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return BelongsTo<Experience, $this> */
    public function experience(): BelongsTo
    {
        return $this->belongsTo(Experience::class)->withTrashed();
    }

    /** @return HasMany<ContactReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(ContactReply::class)->orderBy('id');
    }

    /** The first line of the message, for lists and subjects. */
    public function subject(): string
    {
        return mb_strimwidth(trim((string) strtok(trim($this->message), "\n")), 0, 80, '…');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ContactStatus::class,
            'preferred_date' => 'immutable_date',
            'replied_at' => 'immutable_datetime',
        ];
    }
}
