<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A mistaken supplier payment was reversed. Held until the reversal commits; Finance writes
 * the mirror ledger entry from it — `supplier_payment`, direction **in**, cash, not revenue
 * (rule 10), source `supplier_payment_reversal` — dated `reversedOn`, so the original stays
 * on its own day (rule 8). Carries everything the listener needs so Finance never reads
 * Purchasing's tables.
 */
final readonly class SupplierPaymentReversed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $reversalId,
        public int $paymentId,
        public int $supplierId,
        /** Decimal string, 2 dp, positive — the original payment's amount. */
        public string $amount,
        /** Dhaka calendar date, Y-m-d. */
        public string $reversedOn,
        public string $supplierName,
    ) {}
}
