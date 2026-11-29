<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Contracts;

/**
 * Units already on their way: open purchase orders (ordered or partially received) that have
 * not been received yet, per variant at one location. Only Purchasing knows which PO states are
 * open, so Purchasing implements this (`IncomingStock`) and Inventory's replenishment reads it
 * to keep a purchase-order suggestion from re-ordering stock that is already coming (owner
 * decision 2026-11-29). Read-only: never part of on_hand, available or the stock state.
 */
interface IncomingPurchases
{
    /**
     * @param  list<int>  $variantIds
     * @param  int|null  $locationId  only POs delivering to this location; null = every location
     * @return array<int, array{units: int, next_expected: string|null}> variant id → open units and the earliest expected date
     */
    public function forVariants(array $variantIds, ?int $locationId = null): array;
}
