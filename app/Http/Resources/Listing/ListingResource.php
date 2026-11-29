<?php

namespace App\Http\Resources\Listing;

use App\Http\Resources\ApiResource;
use App\Models\Boat;
use App\Support\Listing\ListingState;
use Illuminate\Http\Request;

/** The owner's listing as the wizard shows it (PLAN 6.2) — the answer to every step it saves. */
class ListingResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Boat $boat */
        $boat = $this->resource;

        return ListingState::for($boat->fresh() ?? $boat);
    }
}
