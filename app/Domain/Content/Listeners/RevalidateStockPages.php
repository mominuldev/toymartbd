<?php

declare(strict_types=1);

namespace App\Domain\Content\Listeners;

use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Services\RevalidationBuffer;
use App\Domain\Inventory\Events\StockLevelChanged;

/**
 * StockLevelChanged → purge the product's page (stock state, low-stock count). Product lists
 * read only the in-stock flag, so `products` is purged by RevalidateListings, and only when
 * that flag flips (audit A-3) — not by every reservation. Merged over a short window
 * (RevalidationBuffer). Tag vocabulary: docs/api/revalidation.md.
 */
final class RevalidateStockPages
{
    public function handle(StockLevelChanged $event): void
    {
        $slug = Product::withTrashed()->whereKey($event->productId)->value('slug');
        if (! is_string($slug)) {
            return;
        }

        RevalidationBuffer::add(['product:'.$slug]);
    }
}
