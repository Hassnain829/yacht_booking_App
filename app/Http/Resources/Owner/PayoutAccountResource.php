<?php

namespace App\Http\Resources\Owner;

use App\Enums\ConnectStatus;
use App\Http\Resources\ApiResource;
use App\Models\OwnerProfile;
use Illuminate\Http\Request;

/** The owner's payout account as the payouts page shows it (PLAN 7.1): its status and the bank's last 4 digits only. */
class PayoutAccountResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var OwnerProfile|null $profile */
        $profile = $this->resource;
        $status = $profile?->connect_status ?? ConnectStatus::None;

        return [
            'status' => $status->value,
            'label' => $status->label(),
            'payouts_enabled' => (bool) $profile?->canReceivePayouts(),
            'bank' => $profile?->payout_last4 ? trim($profile->payout_bank_name.' •••• '.$profile->payout_last4) : null,
        ];
    }
}
