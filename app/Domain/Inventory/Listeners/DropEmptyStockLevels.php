<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Listeners;

use App\Domain\Catalog\Events\ProductDeleting;
use App\Domain\Inventory\Models\StockLevel;

/**
 * ProductDeleting → remove the variants' stock_levels rows. DeleteUnusedProduct has already
 * refused a product with any stock movement, so these rows are all zeros (they may hold only a
 * reorder point). Runs inside that transaction. A row that does hold stock is left alone, and
 * its foreign key then stops the delete.
 */
final class DropEmptyStockLevels
{
    public function handle(ProductDeleting $event): void
    {
        StockLevel::query()
            ->whereIn('variant_id', $event->variantIds)
            ->where('on_hand', 0)
            ->where('reserved', 0)
            ->delete();
    }
}
