<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Listeners;

use App\Domain\Catalog\Events\ProductDeleting;
use App\Domain\Marketing\Actions\SavePromotion;
use App\Domain\Marketing\Events\PromotionChanged;
use App\Domain\Marketing\Models\FlashSaleItem;
use App\Domain\Marketing\Models\Promotion;

/**
 * ProductDeleting → take the product out of its flash sales; the sales themselves stay. Runs
 * inside the deleting transaction. The product has no orders, so no unit was ever claimed.
 */
final class DropDeletedProductFromFlashSales
{
    public function handle(ProductDeleting $event): void
    {
        $items = FlashSaleItem::query()->whereIn('variant_id', $event->variantIds);
        $promotionIds = (clone $items)->distinct()->pluck('promotion_id')->all();
        if ($promotionIds === []) {
            return;
        }

        // Promotion first, then its items: the order PromotionUsages and SavePromotion lock in.
        $promotions = Promotion::query()->whereKey($promotionIds)->orderBy('id')->lockForUpdate()->get();
        $slugs = $promotions->mapWithKeys(static fn (Promotion $p): array => [$p->id => SavePromotion::slugs($p)]);
        $items->delete();

        foreach ($promotions as $promotion) {
            PromotionChanged::dispatch($promotion->id, true, $slugs[$promotion->id]);
        }
    }
}
