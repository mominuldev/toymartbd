<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Seo;

use App\Domain\Seo\Models\SeoMeta;
use App\Domain\Seo\SearchConsole\SearchConsoleClient;
use App\Domain\Seo\SearchConsole\SearchConsoleSettings;
use App\Domain\Seo\Services\RobotsTxt;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Seo\SubmitSitemapSearchConsoleRequest;
use App\Http\Requests\Admin\Seo\UpdateSearchConsoleSettingsRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Google Search Console integration endpoints (PRD S-06, S-04).
 */
final class SearchConsoleController extends ApiController
{
    /**
     * `GET /seo/search-console/settings` — needs seo.view.
     *
     * @response array{
     *     enabled: bool,
     *     property_url: ?string,
     *     verification_code: ?string,
     *     has_credentials: bool,
     *     client_email_hint: ?string,
     *     is_connected: bool,
     *     demo_mode: bool
     * }
     */
    public function settings(SearchConsoleSettings $settings): JsonResponse
    {
        $this->authorize('viewAny', SeoMeta::class);

        return response()->json($settings->adminView());
    }

    /**
     * `PUT /seo/search-console/settings` — needs seo.manage.
     */
    public function update(
        UpdateSearchConsoleSettingsRequest $request,
        SearchConsoleSettings $settings,
    ): JsonResponse {
        $settings->save($request->validated(), $request->user()?->id);

        return response()->json($settings->adminView());
    }

    /**
     * `POST /seo/search-console/test` — test API connectivity; needs seo.manage.
     *
     * @response array{success: bool, message: string}
     */
    public function test(Request $request, SearchConsoleClient $client): JsonResponse
    {
        $this->authorize('create', SeoMeta::class);

        return response()->json($client->testConnection());
    }

    /**
     * `GET /seo/search-console/performance` — clicks, impressions, queries; needs seo.view.
     */
    public function performance(Request $request, SearchConsoleClient $client): JsonResponse
    {
        $this->authorize('viewAny', SeoMeta::class);

        $days = (int) $request->query('days', 28);
        $days = max(7, min(90, $days));
        $refresh = $request->boolean('refresh');

        return response()->json($client->queryPerformance($days, $refresh));
    }

    /**
     * `POST /seo/search-console/submit-sitemap` — submit sitemap to Google; needs seo.manage.
     */
    public function submitSitemap(
        SubmitSitemapSearchConsoleRequest $request,
        SearchConsoleClient $client,
    ): JsonResponse {
        /** @var string $sitemapUrl */
        $sitemapUrl = $request->input('sitemap_url') ?: RobotsTxt::sitemapUrl();

        return response()->json($client->submitSitemap($sitemapUrl));
    }
}
