<?php

namespace App\Models;

use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A guest review on the home page's carousel (10.C.2, Admin → Website → Reviews): the guest's name as they agreed to
 * show it, the trip, the stars and their words. Shown ones go out in `sort` order (PublicCatalog::reviews()).
 */
#[Fillable(['name', 'trip', 'rating', 'quote', 'is_active', 'sort'])]
#[Hidden(['id'])]
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use HasFactory, HasUlids;

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @param  Builder<self>  $query */
    public function scopeShown(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['rating' => 'integer', 'is_active' => 'boolean', 'sort' => 'integer'];
    }
}
