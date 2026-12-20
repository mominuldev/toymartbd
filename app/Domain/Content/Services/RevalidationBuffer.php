<?php

declare(strict_types=1);

namespace App\Domain\Content\Services;

use App\Domain\Content\Jobs\FlushStorefrontRevalidation;
use App\Domain\Content\Jobs\RevalidateStorefrontTags;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Merges storefront purges over a short window into one request (audit A-3). Every order
 * reserves, releases and moves stock, and each change purges its product page; without
 * this each one was its own revalidation job and HTTP call.
 *
 * add() puts the tags in a pending set (cache, under a lock) and dispatches a
 * FlushStorefrontRevalidation delayed by the window. That job is unique until it starts
 * processing, so while one is waiting, later adds only grow the set. When it runs it takes
 * the whole set and sends it through RevalidateStorefrontTags (signing, retries, 50-tag
 * chunks). A tag added after the take dispatches the next flush, so none is lost.
 *
 * With a window of 0 (`services.storefront.revalidate_window`), or when the lock cannot be
 * had, the tags are sent at once — a purge is never dropped to save a request.
 */
final class RevalidationBuffer
{
    public const string KEY = 'storefront:revalidate:pending';

    /** @param  list<string>  $tags */
    public static function add(array $tags): void
    {
        $tags = array_values(array_unique($tags));
        if ($tags === []) {
            return;
        }

        $window = self::window();
        if ($window === 0) {
            RevalidateStorefrontTags::dispatch($tags);

            return;
        }

        try {
            Cache::lock(self::KEY.':lock', 10)->block(5, static function () use ($tags, $window): void {
                $pending = Cache::get(self::KEY, []);
                $pending = is_array($pending) ? $pending : [];
                // Kept well past the window: it only outlives a flush that never ran.
                Cache::put(self::KEY, array_values(array_unique([...$pending, ...$tags])), now()->addSeconds($window * 30 + 600));
            });
        } catch (LockTimeoutException) {
            RevalidateStorefrontTags::dispatch($tags);

            return;
        }

        FlushStorefrontRevalidation::dispatch()->delay($window);
    }

    /**
     * Take every pending tag.
     *
     * @return list<string>
     */
    public static function take(): array
    {
        $tags = Cache::lock(self::KEY.':lock', 10)->block(5, static fn (): mixed => Cache::pull(self::KEY, []));

        return is_array($tags) ? array_values(array_filter($tags, is_string(...))) : [];
    }

    public static function window(): int
    {
        return max(0, (int) config('services.storefront.revalidate_window', 0));
    }
}
