<?php

namespace App\Http\Resources\Owner;

use App\Http\Resources\ApiResource;
use App\Models\BookingComplaint;
use Illuminate\Http\Request;

/** The owner's response to a report, as saved (PLAN 7.4). */
class ComplaintResponseResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var BookingComplaint $complaint */
        $complaint = $this->resource;

        return [
            'id' => $this->publicId(),
            'response' => (string) $complaint->owner_response,
            'responded_at' => self::iso($complaint->owner_responded_at),
        ];
    }
}
