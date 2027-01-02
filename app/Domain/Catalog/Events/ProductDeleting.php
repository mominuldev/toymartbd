<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A never-sold product is about to be deleted for good. Fired INSIDE the Action's transaction,
 * before the rows go, so each domain can drop what it holds on it (stock, cart
 * lines, flash-sale lines, SEO fields) and a failure rolls everything back. Listeners must be synchronous.
 * After commit, ProductChanged follows as for any other product write.
 */
final readonly class ProductDeleting
{
    use Dispatchable;

    /** @param  list<int>  $variantIds  every variant, archived included, ascending */
    public function __construct(public int $productId, public array $variantIds) {}
}
