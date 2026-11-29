<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Services;

use App\Domain\Inventory\Contracts\IncomingPurchases;
use App\Domain\Purchasing\Enums\PurchaseStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Incoming stock: units on open purchase orders — ordered or partially received — that have
 * not arrived yet, per variant (Σ quantity_ordered − quantity_received over open lines).
 *
 * A **query, not a stored projection** (DATABASE-DESIGN §3.2, decided 2026-11-29): the open
 * quantity already lives in `purchase_items`, so a copy in `stock_levels.incoming` would need
 * writing from every PO Action (place, receive, cancel, close short) across the Purchasing →
 * Inventory boundary and a reconciliation for when it drifts — for a handful of open POs.
 * Being read-only here, it can never touch on_hand, reserved, available or the stock-movement
 * invariant. A draft is not incoming (nothing was ordered); a cancelled or closed-short PO
 * brings nothing more; a received PO has nothing left.
 *
 * It implements Inventory's IncomingPurchases seam, so a replenishment order quantity
 * subtracts what is already on order without Inventory depending on Purchasing (deptrac).
 */
final class IncomingStock implements IncomingPurchases
{
    /**
     * @param  list<int>  $variantIds
     * @param  int|null  $locationId  only POs delivering to this location; null = every location
     * @return array<int, array{units: int, next_expected: string|null}> variant id → open units and the earliest expected date
     */
    public function forVariants(array $variantIds, ?int $locationId = null): array
    {
        if ($variantIds === []) {
            return [];
        }

        return $this->collect(
            $this->base()
                ->whereIn('purchase_items.variant_id', $variantIds)
                ->when($locationId !== null, static fn (Builder $q) => $q->where('purchases.location_id', $locationId))
        );
    }

    /** @return array<int, array{units: int, next_expected: string|null}> every variant of the product, all locations */
    public function forProduct(int $productId): array
    {
        return $this->collect(
            $this->base()
                ->join('product_variants', 'product_variants.id', '=', 'purchase_items.variant_id')
                ->where('product_variants.product_id', $productId)
        );
    }

    private function base(): Builder
    {
        return DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereIn('purchases.status', [PurchaseStatus::Ordered->value, PurchaseStatus::PartiallyReceived->value])
            ->whereColumn('purchase_items.quantity_received', '<', 'purchase_items.quantity_ordered')
            ->groupBy('purchase_items.variant_id')
            ->select('purchase_items.variant_id')
            ->selectRaw('SUM(purchase_items.quantity_ordered - purchase_items.quantity_received) as units')
            ->selectRaw('MIN(purchases.expected_date) as next_expected');
    }

    /** @return array<int, array{units: int, next_expected: string|null}> */
    private function collect(Builder $query): array
    {
        $out = [];
        foreach ($query->get() as $row) {
            $next = is_string($row->next_expected ?? null) ? substr($row->next_expected, 0, 10) : null;
            $out[(int) $row->variant_id] = ['units' => (int) $row->units, 'next_expected' => $next];
        }

        return $out;
    }
}
