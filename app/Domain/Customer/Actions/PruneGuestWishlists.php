<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Customer\Models\GuestWishlist;
use Illuminate\Support\Facades\DB;

/**
 * Expired guest wishlist cleanup — the twin of {@see \App\Domain\Cart\Actions\PruneExpiredCarts}.
 * Deletes lists whose sliding expiry ({@see GuestWishlist::LIFETIME_DAYS} after the last save or
 * remove) has passed; their items go with them (FK cascade). An expired token already resolves to
 * nothing, so there is no grace period. Nothing else references a guest list.
 *
 * Bounded per run ({@see handle()} `$limit`), oldest first, each chunk its own short transaction.
 */
final class PruneGuestWishlists
{
    public const int CHUNK = 500;

    /** @return int lists deleted */
    public function handle(int $limit = 5000): int
    {
        $deleted = 0;

        while ($deleted < $limit) {
            $ids = GuestWishlist::query()
                ->where('expires_at', '<=', now())
                ->orderBy('expires_at')
                ->limit(min(self::CHUNK, $limit - $deleted))
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $deleted += DB::transaction(static fn (): int => GuestWishlist::query()->whereIn('id', $ids)->delete());
        }

        return $deleted;
    }
}
