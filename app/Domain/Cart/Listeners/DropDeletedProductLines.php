<?php

declare(strict_types=1);

namespace App\Domain\Cart\Listeners;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Cart\Services\CartPricing;
use App\Domain\Catalog\Events\ProductDeleting;

/**
 * ProductDeleting → take the product out of every cart and refresh the totals stored on the
 * carts still in use. Runs inside the deleting transaction. The shopper did nothing, so the
 * cart's age and lifetime stay as they were.
 */
final readonly class DropDeletedProductLines
{
    public function __construct(private CartPricing $pricing) {}

    public function handle(ProductDeleting $event): void
    {
        $lines = CartItem::query()->whereIn('variant_id', $event->variantIds);
        $cartIds = (clone $lines)->distinct()->pluck('cart_id')->all();
        if ($cartIds === []) {
            return;
        }

        $open = Cart::query()->open()->whereKey($cartIds)->orderBy('id')->lockForUpdate()->get();
        $lines->delete();

        foreach ($open as $cart) {
            $this->pricing->refreshStored($cart);
        }
    }
}
