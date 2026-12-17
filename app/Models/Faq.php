<?php

namespace App\Models;

use Database\Factories\FaqFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A question and its answer (10.C.2, Admin → Website → FAQs), shown on the home page's FAQ (`on_home`) and / or the
 * Contact page's "Quick answers" (`on_contact`), in `sort` order (PublicCatalog::faqs()).
 */
#[Fillable(['question', 'answer', 'on_home', 'on_contact', 'is_active', 'sort'])]
#[Hidden(['id'])]
class Faq extends Model
{
    /** @use HasFactory<FaqFactory> */
    use HasFactory, HasUlids;

    /** Where a question can show: place => its column. */
    public const PLACES = ['home' => 'on_home', 'contact' => 'on_contact'];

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
        return ['on_home' => 'boolean', 'on_contact' => 'boolean', 'is_active' => 'boolean', 'sort' => 'integer'];
    }
}
