<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Customer\DTOs\WishlistMerge;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\GuestWishlist;
use App\Domain\Customer\Models\GuestWishlistItem;
use App\Domain\Customer\Models\WishlistItem;
use Illuminate\Support\Facades\DB;

/**
 * Merge a guest wishlist into the customer's `wishlist_items` at sign-in — the wishlist twin of
 * {@see \App\Domain\Cart\Actions\MergeGuestCart}, called from the same four sign-in endpoints
 * with the `X-Wishlist-Token` the storefront forwarded.
 *
 * - A toy already on the account list stays as it is (one row per customer and product).
 * - New toys move across newest first, keeping when they were saved, until the account list
 *   reaches {@see WishlistItem::MAX_ITEMS}; any beyond the cap are dropped, never an error —
 *   a sign-in must not fail on a full wishlist.
 * - The guest list is deleted, so its token stops resolving and a retried sign-in merges nothing
 *   twice (idempotent).
 *
 * The guest list, then the customer row, are locked FOR UPDATE, so two concurrent sign-ins with
 * the same token cannot both merge it. An unknown or expired token is not an error.
 */
final readonly class MergeGuestWishlist
{
    public function handle(string $token, int $customerId): WishlistMerge
    {
        return DB::transaction(function () use ($token, $customerId): WishlistMerge {
            $list = GuestWishlist::forToken($token)->lockForUpdate()->first();
            Customer::query()->whereKey($customerId)->lockForUpdate()->value('id');

            $saved = WishlistItem::query()->where('customer_id', $customerId);
            if ($list === null) {
                return new WishlistMerge(0, $saved->count());
            }

            $have = (clone $saved)->pluck('product_id')->flip();
            $room = max(0, WishlistItem::MAX_ITEMS - $have->count());
            $rows = [];
            foreach (GuestWishlistItem::query()->where('guest_wishlist_id', $list->id)->orderByDesc('id')->get() as $item) {
                if (count($rows) >= $room) {
                    break;
                }
                if ($have->has($item->product_id)) {
                    continue;
                }
                $savedAt = $item->created_at ?? now();
                $rows[] = ['customer_id' => $customerId, 'product_id' => $item->product_id, 'created_at' => $savedAt, 'updated_at' => $savedAt];
            }

            $merged = $rows === [] ? 0 : WishlistItem::query()->insertOrIgnore(array_reverse($rows));
            $list->delete();

            return new WishlistMerge($merged, $saved->count());
        });
    }
}
