<?php

declare(strict_types=1);

namespace App\Domain\Content\Services;

use App\Domain\Content\Exceptions\StorefrontCacheNotCleared;
use App\Domain\Content\Jobs\RevalidateStorefrontTags;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;

/**
 * Drops every cached storefront page at once (Settings › Site & branding › Clear cache; owner
 * request 2026-12-23). Unlike a save's queued purge this waits for the storefront's answer, so
 * staff see whether it worked, and it works while the queue is down.
 *
 * It sends each whole-group tag of the vocabulary, the `sent: false` ones too. Every storefront
 * fetch carries one beside its `{slug}` tag, so these reach every page.
 */
final class StorefrontCache
{
    /** @return list<string> */
    public static function tags(): array
    {
        $whole = array_filter(RevalidateStorefrontTags::vocabulary(), static fn (array $e): bool => ! str_contains($e['tag'], '{'));

        return array_column($whole, 'tag');
    }

    /** @throws StorefrontCacheNotCleared */
    public function clear(): void
    {
        $url = config('services.storefront.url');
        $secret = config('services.storefront.revalidate_secret');
        if (! is_string($url) || $url === '' || ! is_string($secret) || $secret === '') {
            throw StorefrontCacheNotCleared::misconfigured((string) __('store_settings.cache_not_connected'));
        }

        foreach (array_chunk(self::tags(), RevalidateStorefrontTags::MAX_TAGS) as $tags) {
            try {
                $response = RevalidateStorefrontTags::post(rtrim($url, '/').RevalidateStorefrontTags::PATH, $secret, $tags);
            } catch (ConnectionException $e) {
                throw StorefrontCacheNotCleared::unreachable((string) __('store_settings.cache_unreachable'), $e);
            }

            if (! $response->successful()) {
                Log::error('Clear cache: the storefront did not confirm.', ['status' => $response->status()]);
                throw $response->clientError()
                    ? StorefrontCacheNotCleared::misconfigured((string) __('store_settings.cache_refused'))
                    : StorefrontCacheNotCleared::unreachable((string) __('store_settings.cache_unreachable'));
            }
        }
    }
}
