<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Observers;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\ListingStats;

/**
 * A variant's price, status or product feeds the listing projection (audit A-2): any
 * Eloquent write of one — an Action, an import, a factory — refreshes its product's row
 * after commit. Stock changes arrive through StockLevelChanged instead.
 */
final readonly class ListingStatsObserver
{
    public function __construct(private ListingStats $stats) {}

    public function created(ProductVariant $variant): void
    {
        $this->stats->touch($variant->product_id);
    }

    public function updated(ProductVariant $variant): void
    {
        if (! $variant->wasChanged(['price', 'status', 'product_id'])) {
            return;
        }

        $this->stats->touch($variant->product_id, (int) $variant->getOriginal('product_id'));
    }

    public function deleted(ProductVariant $variant): void
    {
        $this->stats->touch($variant->product_id);
    }
}
