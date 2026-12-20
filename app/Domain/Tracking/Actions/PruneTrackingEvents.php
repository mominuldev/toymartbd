<?php

declare(strict_types=1);

namespace App\Domain\Tracking\Actions;

use App\Support\Retention\ChunkedDelete;

/**
 * Retention for `tracking_events` (audit A-4, owner decision 2026-12-21): rows recorded more
 * than `retention.tracking_events_days` (90) ago are deleted. Visitor analytics reads these
 * rows and cannot be rolled up per day (it counts distinct sessions over the range), so a range
 * reaching further back says so (`tracking.events_complete`). Returns the rows deleted.
 */
final readonly class PruneTrackingEvents
{
    public function handle(?int $days = null): int
    {
        $days ??= (int) config('retention.tracking_events_days', 90);

        return ChunkedDelete::olderThan('tracking_events', 'created_at', now()->subDays($days));
    }
}
