<?php

namespace App\Http\Resources\Owner;

use App\Http\Resources\ApiResource;
use App\Models\Payout;
use Illuminate\Http\Request;

/**
 * A withdrawal as the owner sees it (PLAN 7.5): never the transfer id, the attempts or the team's internal notes.
 *
 * @property Payout $resource
 */
class WithdrawalResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $payout = $this->resource;

        return [
            'id' => $this->publicId(),
            'reference' => $payout->reference,
            'amount_cents' => $payout->amount_cents,
            'status' => $payout->status->value,
            'status_label' => $payout->status->ownerLabel(),
            'destination' => $payout->destination,
            'requested_at' => self::iso($payout->requested_at),
        ];
    }
}
