<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Settings;

use App\Domain\Content\Blocks\Services\HomeLayoutCache;
use App\Domain\Content\Services\StorefrontCache;
use App\Domain\Inventory\Services\StockOverview;
use App\Domain\Search\Services\SpellingSuggester;
use App\Domain\Seo\Services\RedirectMap;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\StoreSettings\ClearStorefrontCacheRequest;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Response;

/**
 * The admin's one "Clear cache" action (topbar, and Store settings › Site & branding;
 * docs/api/store-settings.md).
 *
 * The API's own rebuildable copies go first, so the storefront cannot refill from an old one.
 * Never `Cache::flush()`: the same store holds bKash tokens, idempotency keys, locks, sign-in
 * steps and the schedulers' cursors, which are state and not copies.
 */
final class StorefrontCacheController extends ApiController
{
    /**
     * `POST /settings/storefront-cache/clear` — drops every cached copy now: the API's published layouts,
     * redirect map, search vocabulary and low-stock counts, then every storefront page. 204 only once
     * the storefront confirmed. Needs settings.update; rate-limited.
     */
    #[OpenApiResponse(409, 'The storefront address or secret is missing or wrong (`conflict`)')]
    #[OpenApiResponse(503, 'The storefront did not answer (`service-unavailable`)')]
    #[OpenApiResponse(429, 'Too many clears (`too-many-requests`)')]
    public function clear(ClearStorefrontCacheRequest $request, HomeLayoutCache $layouts, StorefrontCache $cache): Response
    {
        $layouts->forgetAll();
        RedirectMap::forget();
        SpellingSuggester::forgetVocabulary();
        StockOverview::forgetLowCounts();
        $cache->clear();

        return response()->noContent();
    }
}
