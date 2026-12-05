<?php

declare(strict_types=1);

namespace App\Domain\Seo\Listeners;

use App\Domain\Catalog\Events\BrandChanged;
use App\Domain\Catalog\Events\CategoryChanged;
use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Content\Events\CmsPageChanged;
use App\Domain\Seo\Events\SeoPagesStale;
use App\Domain\Seo\Events\SitemapStale;
use App\Domain\Seo\Jobs\GenerateSitemaps;

/**
 * Keeps the sitemaps current without waiting for the nightly build (docs/api/seo.md §5): a
 * product, category, brand, static page, blog post or SEO document that changes queues a
 * rebuild DELAY_SECONDS later. GenerateSitemaps is unique until it starts, so a burst of edits
 * (a bulk import, a session in the editor) collapses into one build, and an edit made while a
 * build runs queues the next one. Stock changes are not listened to: they add or remove no URL.
 */
final class QueueSitemapRebuild
{
    public const int DELAY_SECONDS = 120;

    public function handle(ProductChanged|CategoryChanged|BrandChanged|CmsPageChanged|SitemapStale|SeoPagesStale $event): void
    {
        // SeoPagesStale also announces the rebuilt sitemaps, redirects and robots.txt; only a
        // changed SEO document (noindex, sitemap_exclude, canonical) touches the URL list.
        if ($event instanceof SeoPagesStale && ! in_array('seo', $event->tags, true)) {
            return;
        }

        GenerateSitemaps::dispatch()->delay(self::DELAY_SECONDS);
    }
}
