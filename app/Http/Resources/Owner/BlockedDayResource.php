<?php

namespace App\Http\Resources\Owner;

use App\Enums\BlockType;
use App\Http\Resources\ApiResource;
use App\Models\BoatBlock;
use Illuminate\Http\Request;

/** A day blocked on the owner's calendar (PLAN 6.5): its date (Chicago), reason, and whether the owner can unblock it. */
class BlockedDayResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var BoatBlock $block */
        $block = $this->resource;

        return [
            'id' => $block->ulid,
            'date' => $block->starts_at->setTimezone(config('app.display_timezone'))->toDateString(),
            'reason' => $block->reason,
            'removable' => $block->type === BlockType::OwnerBlock,
        ];
    }
}
