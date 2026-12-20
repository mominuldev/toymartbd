<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Seo;

use App\Domain\Seo\Models\SeoMeta;
use App\Domain\Seo\SearchConsole\SearchConsoleClient;
use App\Domain\Seo\SearchConsole\SearchConsoleSettings;
use App\Domain\Seo\Services\RobotsTxt;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Seo\SearchConsolePerformanceRequest;
use App\Http\Requests\Admin\Seo\SubmitSitemapSearchConsoleRequest;
use App\Http\Requests\Admin\Seo\TestSearchConsoleRequest;
use App\Http\Requests\Admin\Seo\UpdateSearchConsoleSettingsRequest;
use App\Http\Resources\Admin\Seo\SearchConsolePerformanceResource;
use App\Http\Resources\Admin\Seo\SearchConsoleSettingsResource;
use App\Http\Resources\Admin\Seo\SearchConsoleSitemapSubmissionResource;
use App\Http\Resources\Admin\Seo\SearchConsoleTestResource;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Google Search Console integration endpoints (PRD S-06, S-04).
 *
 * Without demo mode there are no made-up figures (audit S-3): not connected is a 409
 * `search-console-not-connected`, a Google failure a 503 `search-console-unavailable` with the
 * reason code, and Google's own error text never reaches the client.
 */
final class SearchConsoleController extends ApiController
{
    /** At most one forced refresh (a Google call past the cache) per this many seconds, store-wide. */
    public const int REFRESH_DECAY_SECONDS = 60;

    /** `GET /seo/search-console/settings` — needs seo.view. */
    public function settings(SearchConsoleSettings $settings): SearchConsoleSettingsResource
    {
        $this->authorize('viewAny', SeoMeta::class);

        return new SearchConsoleSettingsResource($settings->adminView());
    }

    /** `PUT /seo/search-console/settings` — needs seo.manage. */
    public function update(
        UpdateSearchConsoleSettingsRequest $request,
        SearchConsoleSettings $settings,
    ): SearchConsoleSettingsResource {
        $settings->save($request->validated(), $request->user()?->id);

        return new SearchConsoleSettingsResource($settings->adminView());
    }

    /** `POST /seo/search-console/test` — test API connectivity; needs seo.manage. */
    public function test(TestSearchConsoleRequest $request, SearchConsoleClient $client): SearchConsoleTestResource
    {
        return new SearchConsoleTestResource($client->testConnection());
    }

    /**
     * `GET /seo/search-console/performance` — clicks, impressions, queries; needs seo.view.
     * `?days=` 7–90 (clamped, default 28). `?refresh=1` skips the one-hour cache, at most once a
     * minute store-wide; past that it is served from the cache like a plain read.
     */
    #[OpenApiResponse(409, 'Search Console is not connected and demo mode is off (`search-console-not-connected`)')]
    #[OpenApiResponse(503, 'Google refused or could not be reached (`search-console-unavailable`; `errors[0].message` is the reason)')]
    public function performance(SearchConsolePerformanceRequest $request, SearchConsoleClient $client): SearchConsolePerformanceResource
    {
        $refresh = $request->refresh()
            && RateLimiter::attempt('seo:search-console:refresh', 1, static fn (): bool => true, self::REFRESH_DECAY_SECONDS);

        return new SearchConsolePerformanceResource($client->queryPerformance($request->days(), $refresh));
    }

    /** `POST /seo/search-console/submit-sitemap` — submit sitemap to Google; needs seo.manage. */
    #[OpenApiResponse(409, 'Search Console is not connected and demo mode is off (`search-console-not-connected`)')]
    public function submitSitemap(
        SubmitSitemapSearchConsoleRequest $request,
        SearchConsoleClient $client,
    ): SearchConsoleSitemapSubmissionResource {
        /** @var string $sitemapUrl */
        $sitemapUrl = $request->input('sitemap_url') ?: RobotsTxt::sitemapUrl();

        return new SearchConsoleSitemapSubmissionResource($client->submitSitemap($sitemapUrl));
    }
}
