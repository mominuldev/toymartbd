<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Actions;

use App\Domain\Cart\Exceptions\CartClosed;
use App\Domain\Cart\Models\Cart;
use App\Domain\Ordering\Enums\FollowUpOutcome;
use App\Domain\Ordering\Models\CartFollowUp;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Log a staff call about an unfinished order. The cart row is locked so a call cannot be
 * logged against a checkout that became an order a moment ago; a closed cart is refused.
 */
final class RecordCartFollowUp
{
    /** @throws CartClosed */
    public function handle(int $cartId, FollowUpOutcome $outcome, ?string $note, ?DateTimeInterface $callbackAt, ?int $userId): CartFollowUp
    {
        return DB::transaction(function () use ($cartId, $outcome, $note, $callbackAt, $userId): CartFollowUp {
            $cart = Cart::query()->lockForUpdate()->find($cartId);
            if ($cart === null || $cart->converted_at !== null || $cart->merged_into_cart_id !== null) {
                throw new CartClosed($cartId);
            }

            return CartFollowUp::query()->create([
                'cart_id' => $cart->id,
                'outcome' => $outcome,
                'note' => $note,
                'callback_at' => $outcome === FollowUpOutcome::CallBack ? $callbackAt : null,
                'user_id' => $userId,
            ])->load('user');
        });
    }
}
