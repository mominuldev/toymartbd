<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Exceptions;

use LogicException;

/** A write the append-only points ledger refuses (rule 8). A programming error, never a user error. */
final class LoyaltyLedgerViolation extends LogicException
{
    public static function appendOnly(): self
    {
        return new self('loyalty_transactions is append-only: correct a row with a new reversing row.');
    }
}
