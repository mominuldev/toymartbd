<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront\Seo;

use App\Domain\Seo\Actions\RecordRedirectHit;
use App\Domain\Seo\Events\SeoPagesStale;
use App\Domain\Seo\Models\SeoMeta;
use App\Domain\Seo\SearchConsole\SearchConsoleSettings;
use App\Domain\Seo\Services\LlmsTxt;
use App\Domain\Seo\Services\RedirectMap;
use App\Domain\Seo\Services\RobotsTxt;
use App\Domain\Seo\Services\SeoSubjects;
use App\Domain\Seo\Services\SitemapBuilder;
use App\Domain\Seo\Services\SiteTitle;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Storefront\Seo\RecordRedirectHitRequest;
use App\Http\Resources\Storefront\Seo\StorefrontSeoResource;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The storefront's SEO reads (docs/api/seo.md §3): head data, redirects, sitemaps, robots.txt. */
final class SeoController extends ApiController
{
    /**
     * `GET /seo/settings` — title template & search console verification.
     *
     * @response array{site_name: string, title_separator: string, google_site_verification: ?string}
     */
    public function settings(SearchConsoleSettings $searchConsole): JsonResponse
    {
        return response()->json([
            'site_name' => SiteTitle::siteName(),
            'title_separator' => SiteTitle::separator(),
            'google_site_verification' => $searchConsole->verificationCode(),
        ]);
    }

    /** `GET /seo/{type}/{slug}` — effective SEO of a live page, both locales; 404 when not live. */
    public function show(string $type, string $slug, SeoSubjects $subjects): StorefrontSeoResource
    {
        $subject = $subjects->for($type)?->findBySlug($slug);
        if ($subject === null || ! $subject->isLive) {
            throw new NotFoundHttpException;
        }

        return new StorefrontSeoResource($subject, SeoMeta::for($subject->type, $subject->id)->first());
    }

    /**
     * `GET /redirects` — the whole collapsed redirect map (manual + slug history), live
     * URLs pruned, no chains, no loops. Paths are locale-independent.
     *
     * @response array{redirects: list<array{id: int|null, from: string, to: string, status: 301|302}>}
     */
    public function redirects(RedirectMap $map): JsonResponse
    {
        return response()->json(['redirects' => $map->entries()]);
    }

    /** `POST /redirects/{id}/hit` — count one storefront hit on a manual redirect. */
    public function hit(RecordRedirectHitRequest $request, int $id, RecordRedirectHit $record): Response
    {
        $record->handle($id);

        return response()->noContent();
    }

    /**
     * `GET /sitemaps/{file}` — one sitemap file (XML) from the last build; 404 when absent. A
     * missing index is built on the spot, so the sitemap never depends on the queue running.
     */
    public function sitemap(string $file, SitemapBuilder $builder): Response
    {
        $xml = SitemapBuilder::read($file);
        if ($xml === null && $file === 'sitemap.xml') {
            $xml = $this->buildIndexNow($builder);
        }
        if ($xml === null) {
            throw new NotFoundHttpException;
        }

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * The index is missing — never built on this server, or its files are gone. Build it here
     * rather than queue it: on shared hosting the queue runs from cron, and a sitemap that waits
     * on a worker that is not running stays a 503 forever (2026-12-06: smartjunior.com.bd served
     * "Sitemap not available" for days). One build at a time; a request that waits out another's
     * build reads its result. Then purge the storefront's copies, as the queued job does.
     */
    private function buildIndexNow(SitemapBuilder $builder): ?string
    {
        try {
            return Cache::lock('seo:sitemaps:inline', 300)->block(30, static function () use ($builder): ?string {
                $xml = SitemapBuilder::read('sitemap.xml');
                if ($xml !== null) {
                    return $xml;
                }
                $builder->build();
                SeoPagesStale::dispatch(['sitemaps']);

                return SitemapBuilder::read('sitemap.xml');
            });
        } catch (LockTimeoutException) {
            return null;
        }
    }

    /** `GET /llms` — llms.txt as served (Markdown, as text/plain), docs/api/seo.md §5a. */
    public function llms(LlmsTxt $llms): Response
    {
        return response($llms->render(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** `GET /robots` — robots.txt as served (text/plain), the sitemap line guaranteed. */
    public function robots(): Response
    {
        return response(RobotsTxt::served(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
