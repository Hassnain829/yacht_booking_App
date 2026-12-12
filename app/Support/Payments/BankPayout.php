<?php

namespace App\Support\Payments;

use App\Enums\PlatformPayoutStatus;
use Carbon\CarbonImmutable;

/** A payout of the platform's share to its business bank (D27), as the provider reports it. */
final readonly class BankPayout
{
    public function __construct(
        public string $id,
        public PlatformPayoutStatus $status,
        public ?CarbonImmutable $arrivalDate = null,
        public ?string $failureReason = null,
    ) {}
}
