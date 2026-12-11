<?php

namespace App\Http\Resources\Account;

use App\Http\Resources\ApiResource;
use App\Models\BookingComplaint;
use Illuminate\Http\Request;

/** The guest's problem report, just sent (PLAN 7.4): only what the trip page shows. */
class ComplaintResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var BookingComplaint $complaint */
        $complaint = $this->resource;

        return [
            'id' => $this->publicId(),
            'category' => $complaint->category->value,
            'category_label' => $complaint->category->label(),
            'status' => $complaint->status->value,
            'opened_at' => self::iso($complaint->opened_at),
        ];
    }
}
