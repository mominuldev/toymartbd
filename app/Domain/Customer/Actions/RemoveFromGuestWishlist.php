<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Customer\Exceptions\GuestWishlistNotFound;
use App\Domain\Customer\Models\GuestWishlist;
use App\Domain\Customer\Models\GuestWishlistItem;
use Illuminate\Support\Facades\DB;

/**
 * Unsave a toy from a guest wishlist. Removing one not on the list is a no-op, so a retried tap
 * is harmless; an unknown or expired token is a 404. Slides the list's expiry forward.
 */
final readonly class RemoveFromGuestWishlist
{
    public function handle(string $token, int $productId): void
    {
        DB::transaction(function () use ($token, $productId): void {
            $list = GuestWishlist::forToken($token)->lockForUpdate()->first() ?? throw new GuestWishlistNotFound;

            GuestWishlistItem::query()->where('guest_wishlist_id', $list->id)->where('product_id', $productId)->delete();
            $list->extendLifetime();
            $list->save();
        });
    }
}
