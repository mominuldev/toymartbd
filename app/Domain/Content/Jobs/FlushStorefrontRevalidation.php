<?php

declare(strict_types=1);

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Services\RevalidationBuffer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Sends everything RevalidationBuffer collected during its window as one revalidation
 * (audit A-3). Unique until it starts: while one waits, further adds only join its set.
 */
final class FlushStorefrontRevalidation implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public function __construct()
    {
        $this->afterCommit();
        $this->onQueue('realtime');
    }

    /** The uniqueness lock outlives a flush that never runs, then lets the next one through. */
    public function uniqueFor(): int
    {
        return RevalidationBuffer::window() + 300;
    }

    public function handle(): void
    {
        $tags = RevalidationBuffer::take();
        if ($tags !== []) {
            RevalidateStorefrontTags::dispatch($tags);
        }
    }
}
