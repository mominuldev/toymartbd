<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something only the product's own page shows changed — the shop's reply to a review, or a
 * review moderated without moving the card's rating or count (audit FU-W2). Unlike
 * {@see ProductChanged} it purges `product:{slug}` alone: `products` sits on every listing, home
 * block and blog post, so sending it for a review reply emptied the whole storefront cache.
 * Held until the Action's transaction commits.
 */
final readonly class ProductPageChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $productId,
        public string $slug,
    ) {}
}
