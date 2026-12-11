<?php

namespace App\Enums;

/** Whose money a ledger entry is (ledger_entries.account_type, PLAN §6.6): a boat owner now, captains in Phase 8. */
enum LedgerAccount: string
{
    case Owner = 'owner';
    case Captain = 'captain';
}
