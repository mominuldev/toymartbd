<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Customer\Exceptions\GuestWishlistNotFound;
use App\Domain\Customer\Models\GuestWishlist;
use App\Domain\Customer\Models\GuestWishlistItem;
use App\Domain\Customer\Models\WishlistItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Save a toy to a signed-out shopper's wishlist (storefront spec §A22). Without a token a new
 * list is started (`wasRecentlyCreated`, and `plainToken` holds the token — shown once); an
 * unknown or expired token is a 404, never a silent new list. Saving a toy already on the list is
 * a no-op. Capped at {@see WishlistItem::MAX_ITEMS}, like the signed-in list. Every save slides
 * the list's expiry forward.
 *
 * The list row is locked FOR UPDATE, so two concurrent saves to one list cannot both pass the cap.
 */
final readonly class AddToGuestWishlist
{
    public function handle(?string $token, int $productId): GuestWishlist
    {
        return DB::transaction(function () use ($token, $productId): GuestWishlist {
            if ($token === null) {
                $plain = GuestWishlist::newToken();
                $list = new GuestWishlist(['token_hash' => GuestWishlist::hashToken($plain)]);
                $list->plainToken = $plain;
            } else {
                $list = GuestWishlist::forToken($token)->lockForUpdate()->first() ?? throw new GuestWishlistNotFound;
            }

            $list->extendLifetime();
            $list->save();

            $items = GuestWishlistItem::query()->where('guest_wishlist_id', $list->id);
            if (! (clone $items)->where('product_id', $productId)->exists()) {
                if ($items->count() >= WishlistItem::MAX_ITEMS) {
                    throw ValidationException::withMessages(['product_id' => (string) __('account.wishlist.limit', ['max' => WishlistItem::MAX_ITEMS])]);
                }
                GuestWishlistItem::query()->create(['guest_wishlist_id' => $list->id, 'product_id' => $productId]);
            }

            return $list;
        });
    }
}
