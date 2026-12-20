<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Listeners;

use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Services\ListingStats;
use App\Domain\Inventory\Events\StockLevelChanged;

/**
 * StockLevelChanged and ProductChanged → refresh the product's listing row (audit A-2).
 * Both events are already held until their transaction commits. ProductChanged covers a
 * variant written without Eloquent; the observer covers the rest.
 */
final readonly class RefreshListingStatsOnChange
{
    public function __construct(private ListingStats $stats) {}

    public function onStock(StockLevelChanged $event): void
    {
        $this->stats->touch($event->productId);
    }

    public function onProduct(ProductChanged $event): void
    {
        $this->stats->touch($event->productId);
    }
}
