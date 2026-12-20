<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Queries;

use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Models\StockMovement;
use Illuminate\Support\Facades\Log;

/**
 * Where a sale's goods physically left from: the location of its `sale_out` movements
 * (audit C-2). A POS sale consumes stock at its register's branch, a dispatched order at
 * the default warehouse, and the append-only ledger (rule 8) is the one place that says
 * which — the order row does not store it. A customer or courier return restocks there,
 * so a branch sale's return no longer inflates the warehouse and leaves the branch short.
 *
 * Null when the sale has no `sale_out` (nothing shipped, or no variant lines) or —
 * which no write path produces today — when its movements span more than one location;
 * the caller then keeps the default location, as before.
 */
final class SaleLocation
{
    public function of(string $referenceType, int $referenceId): ?int
    {
        $locations = StockMovement::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('type', StockMovementType::SaleOut->value)
            ->distinct()
            ->pluck('location_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if (count($locations) > 1) {
            Log::warning('inventory.sale_location.ambiguous', ['reference_type' => $referenceType, 'reference_id' => $referenceId, 'locations' => $locations]);

            return null;
        }

        return $locations[0] ?? null;
    }
}
