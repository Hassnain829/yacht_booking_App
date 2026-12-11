<?php

namespace App\Http\Resources\Owner;

use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** A one-time Stripe link for the owner (PLAN 7.1): the browser goes there at once. */
class PayoutLinkResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['url' => (string) $this->resource];
    }
}
