<?php

declare(strict_types=1);

namespace App\Domain\Cart\Actions;

use App\Domain\Cart\Exceptions\CartClosed;
use App\Domain\Cart\Models\Cart;

/**
 * Unfinished orders: staff turn a customer's abandoned checkout into a phone order. The
 * customer's cart is locked first (FOR UPDATE) so it cannot be checked out at the same
 * time, then closed with the staff order as its recovered order — its token stops
 * resolving, so the customer cannot place the same order twice. Runs inside the caller's
 * transaction (PlaceManualOrder).
 */
final class ClaimCartForStaffOrder
{
    /** @throws CartClosed */
    public function claim(int $cartId): Cart
    {
        $cart = Cart::query()->lockForUpdate()->find($cartId);
        if ($cart === null || $cart->converted_at !== null || $cart->merged_into_cart_id !== null) {
            throw new CartClosed($cartId);
        }

        return $cart;
    }

    public function close(Cart $cart, int $orderId): void
    {
        $cart->converted_at = now();
        $cart->recovered_order_id = $orderId;
        $cart->save();
    }
}
