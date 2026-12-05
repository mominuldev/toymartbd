<?php

declare(strict_types=1);

namespace App\Domain\Seo\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something the sitemap lists changed, raised by a domain that has no event of its own for it
 * (the blog). Seo answers with a debounced rebuild ({@see \App\Domain\Seo\Listeners\QueueSitemapRebuild}).
 * Held until the transaction commits.
 */
final readonly class SitemapStale implements ShouldDispatchAfterCommit
{
    use Dispatchable;
}
