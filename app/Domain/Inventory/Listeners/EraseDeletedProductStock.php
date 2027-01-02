<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Listeners;

use App\Domain\Catalog\Events\ProductDeleting;
use App\Domain\Inventory\Models\InventoryAlert;
use App\Domain\Inventory\Models\StockAdjustmentItem;
use App\Domain\Inventory\Models\StockLevel;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockTransferItem;
use App\Domain\Inventory\Services\StockOverview;
use Illuminate\Support\Facades\DB;

/**
 * ProductDeleting → erase everything Inventory holds on the variants: levels, movements,
 * alerts and their lines on adjustments and transfers. Runs inside the deleting transaction.
 *
 * The one exception to the append-only stock ledger (rule 8; owner decision 2027-01-02):
 * DeleteUnusedProduct has already refused a product that was ever ordered or purchased. A
 * variant's movements and its levels always go together, so the ledger still sums to the
 * levels. The adjustment and transfer documents stay, and so does any write-off Finance booked.
 */
final class EraseDeletedProductStock
{
    public function handle(ProductDeleting $event): void
    {
        // Rule 9: the levels are locked first, ascending.
        StockLevel::query()->whereIn('variant_id', $event->variantIds)->orderBy('variant_id')->orderBy('location_id')->lockForUpdate()->get(['id']);

        InventoryAlert::query()->whereIn('variant_id', $event->variantIds)->delete();
        StockAdjustmentItem::query()->whereIn('variant_id', $event->variantIds)->delete();
        StockTransferItem::query()->whereIn('variant_id', $event->variantIds)->delete();
        // In bulk, past the model's guard: nowhere else may do this.
        StockMovement::query()->whereIn('variant_id', $event->variantIds)->delete();
        StockLevel::query()->whereIn('variant_id', $event->variantIds)->delete();

        DB::afterCommit(static fn () => rescue(StockOverview::forgetLowCounts(...)));
    }
}
