<?php

declare(strict_types=1);

namespace App\Domain\Seo\Jobs;

use App\Domain\Seo\Events\SeoPagesStale;
use App\Domain\Seo\Services\SitemapBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Rebuild every sitemap, then purge the storefront's cached copies. Runs daily at 03:00
 * Asia/Dhaka (SYSTEM-ARCHITECTURE §7), on demand from SEO → Sitemap & robots, shortly after
 * any content change ({@see \App\Domain\Seo\Listeners\QueueSitemapRebuild}), and when the
 * storefront asks for an index that has never been built.
 *
 * Unique until it starts: further dispatches while one waits are dropped (the debounce), while
 * a change made during a build queues the next one. WithoutOverlapping keeps two builds from
 * swapping files at once.
 */
final class GenerateSitemaps implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    public int $uniqueFor = 1800;

    public function __construct()
    {
        $this->onQueue('index');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('seo:sitemaps'))->releaseAfter(60)->expireAfter(600)];
    }

    public function handle(SitemapBuilder $builder): void
    {
        $builder->build();

        SeoPagesStale::dispatch(['sitemaps']);
    }
}
