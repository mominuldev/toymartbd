<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Listeners;

use App\Domain\Inventory\Events\ReplacementCostsChanged;
use Illuminate\Support\Facades\DB;

/**
 * ReplacementCostsChanged → `product_variants.cost_price` (AUDIT C-9). Runs inside the
 * receipt's transaction (the event is synchronous); a raw update, as before, so no observer
 * or revalidation fires for a cost change. `order_items.cost_price_snapshot` is never touched
 * (rule 7).
 */
final readonly class UpdateVariantCostPrice
{
    public function handle(ReplacementCostsChanged $event): void
    {
        $now = now();
        foreach ($event->costs as $variantId => $cost) {
            DB::table('product_variants')->where('id', $variantId)->update([
                'cost_price' => $cost,
                'updated_at' => $now,
            ]);
        }
    }
}
