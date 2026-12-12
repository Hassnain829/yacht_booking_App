<?php

namespace App\Support\Payments;

/**
 * The platform's own Stripe balance in USD (D27), as Stripe reports it: `available` can be paid out now, `pending`
 * is card money Stripe hasn't released yet (usually two business days).
 */
final readonly class PlatformBalance
{
    public function __construct(
        public int $availableCents,
        public int $pendingCents,
    ) {}

    public function totalCents(): int
    {
        return $this->availableCents + $this->pendingCents;
    }
}
