<?php

declare(strict_types=1);

namespace App\Domain\Content\Listeners;

use App\Domain\Catalog\Events\ProductCopurchasesRebuilt;
use App\Domain\Content\Services\RevalidationBuffer;

/**
 * ProductCopurchasesRebuilt → purge `products`: every product page carries it, and its
 * "Frequently bought together" block reads the rebuilt projection (docs/api/revalidation.md).
 */
final class RevalidateCopurchasePages
{
    public function handle(ProductCopurchasesRebuilt $event): void
    {
        RevalidationBuffer::add(['products']);
    }
}
