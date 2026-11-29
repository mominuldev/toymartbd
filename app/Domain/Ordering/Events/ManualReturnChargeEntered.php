<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Staff recorded a return to origin for an order shipped outside the system (no shipment row)
 * and typed the courier's return charge (owner decision 2026-11-29). Finance books it as a
 * `courier_return_charge` exactly as for a courier return — out, recognised, cash — under the
 * order-scoped source `order_courier_return`. Held until RecordReturnToOrigin's transaction
 * commits; only dispatched for a charge above zero.
 */
final readonly class ManualReturnChargeEntered implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $orderId,
        public string $orderNumber,
        /** Decimal string, > 0. */
        public string $returnCharge,
        /** ISO-8601 instant of the return. */
        public string $returnedAt,
        public ?int $userId = null,
    ) {}
}
