<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Jobs;

use App\Domain\Catalog\Services\ListingStats;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The retry path of ListingStats::flush(): a refresh that failed after its write committed
 * runs again here, on the `realtime` queue. Idempotent — it recomputes from current state.
 */
final class RefreshListingStats implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /** @var list<int> */
    public readonly array $productIds;

    /** @param  list<int>  $productIds */
    public function __construct(array $productIds)
    {
        $this->productIds = array_values(array_unique(array_map(intval(...), $productIds)));
        $this->afterCommit();
        $this->onQueue('realtime');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 30, 120, 600];
    }

    public function handle(ListingStats $stats): void
    {
        $stats->refresh($this->productIds);
    }
}
