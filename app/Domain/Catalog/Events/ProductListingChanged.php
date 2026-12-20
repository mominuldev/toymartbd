<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * These products' listing row changed (audit A-2/A-3): they became listable or stopped
 * being listable, their listing price moved, or their in-stock flag flipped — everything a
 * product card or a listing filter reads from `product_listing_stats`. Dispatched by
 * ListingStats after its refresh commits. A stock change that flips nothing does not fire it.
 */
final readonly class ProductListingChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param  list<int>  $productIds */
    public function __construct(public array $productIds) {}
}
