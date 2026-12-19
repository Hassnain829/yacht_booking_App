<?php

namespace App\Models;

use App\Services\SiteContentService;
use Database\Factories\GalleryPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A photo in the home page's "Moments from the water" (10.C.4, Admin → Website → Gallery). `image_path` is an upload
 * on the public disk (MediaService) or one of the site's own design photos (`images/…`); SiteContentService::imageUrl()
 * turns either into its address. The first eight shown, in `sort` order, go out (PublicCatalog::gallery()).
 */
#[Fillable(['alt', 'caption', 'is_active', 'sort'])]
#[Hidden(['id'])]
class GalleryPhoto extends Model
{
    /** @use HasFactory<GalleryPhotoFactory> */
    use HasFactory, HasUlids;

    /** The home page's grid is drawn for this many photos. */
    public const SHOWN_MAX = 8;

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

    public function url(): string
    {
        return SiteContentService::imageUrl($this->image_path);
    }

    /** Only an uploaded file is ever deleted with the record, never one of the site's own design photos. */
    public function isUpload(): bool
    {
        return ! SiteContentService::isDesignImage($this->image_path);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer'];
    }
}
