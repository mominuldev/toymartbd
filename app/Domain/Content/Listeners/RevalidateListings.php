<?php

declare(strict_types=1);

namespace App\Domain\Content\Listeners;

use App\Domain\Catalog\Events\ProductListingChanged;
use App\Domain\Content\Services\RevalidationBuffer;

/**
 * ProductListingChanged → purge `products` (every listing, rail, search result and product
 * page carries it). Fired only when a product's listing row changes — it became listable
 * or stopped being listable, its in-stock flag flipped, or its lowest price moved — not on
 * every stock change (audit A-3). Tag vocabulary: docs/api/revalidation.md.
 */
final class RevalidateListings
{
    public function handle(ProductListingChanged $event): void
    {
        RevalidationBuffer::add(['products']);
    }
}
