<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One page's edited copy (10.C.3–10.C.4): `key` = the page ('home', 'about', …), `value` = only the fields the admin
 * changed. Read and written only through App\Services\SiteContentService (defaults, limits, cache, audit log).
 */
#[Fillable(['key', 'value'])]
class SiteContent extends Model
{
    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
