<?php

namespace App\Support\Payments;

use App\Enums\ConnectStatus;

/**
 * An owner's Stripe Connect Express account as Stripe reports it (PLAN 7.1): whether the owner finished Stripe's
 * form, whether Stripe pays out and takes transfers, what it still needs, and the bank it pays into (name and last
 * 4 digits only — never the account number).
 */
final readonly class ConnectedAccount
{
    public function __construct(
        public string $id,
        public bool $detailsSubmitted,
        public bool $payoutsEnabled,
        public bool $transfersActive,
        public int $requirementsDue,
        public ?string $disabledReason = null,
        public ?string $bankName = null,
        public ?string $bankLast4 = null,
    ) {}

    /**
     * Active only when Stripe both takes our transfers and pays them out to the bank. Stripe still checking the
     * details is "pending"; anything it asks for (or a disabled account) is "restricted".
     */
    public function status(): ConnectStatus
    {
        if ($this->payoutsEnabled && $this->transfersActive) {
            return ConnectStatus::Active;
        }
        if (! $this->detailsSubmitted) {
            return ConnectStatus::Pending;
        }
        if ($this->requirementsDue > 0 || ($this->disabledReason !== null && $this->disabledReason !== 'requirements.pending_verification')) {
            return ConnectStatus::Restricted;
        }

        return ConnectStatus::Pending;
    }
}
