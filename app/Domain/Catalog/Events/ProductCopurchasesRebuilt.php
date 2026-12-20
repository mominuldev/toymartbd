<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The co-purchase projection was rebuilt and at least one pair changed
 * (RebuildProductCopurchases); a rebuild that changes nothing does not fire it. Every product
 * page carries the `products` tag and its "Frequently bought together" block reads the
 * projection, so Content purges that tag.
 */
final readonly class ProductCopurchasesRebuilt implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $pairs) {}
}
