<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One saved version of a legal page (10.C.5): Terms, Privacy or the Cancellation policy. The newest version of a page
 * is the one on the website. Append-only — a change is a new version, never an edit of an old one, and none is ever
 * deleted. Written only through App\Services\LegalPageService.
 *
 * @property string $page
 * @property string $heading
 * @property string $intro
 * @property string $body
 * @property Carbon $updated_on
 */
#[Fillable(['page', 'heading', 'intro', 'body', 'updated_on', 'user_id'])]
#[Hidden(['id'])]
class LegalPageVersion extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A legal page version is never changed: save a new version.'));
        static::deleting(fn () => throw new LogicException('A legal page version is never deleted.'));
    }

    protected function casts(): array
    {
        return ['updated_on' => 'date'];
    }
}
