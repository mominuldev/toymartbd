<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Support\Retention\ChunkedDelete;

/**
 * Retention for `notification_logs` (audit D-18, owner decision 2026-12-21): log rows older
 * than `retention.notification_logs_days` (365) are deleted. Nothing de-duplicates against
 * them — automation, retargeting and cart-recovery sends keep their own rows, whose
 * `notification_log_id` is set to NULL by the foreign key (§13). Returns the rows deleted.
 */
final readonly class PruneNotificationLogs
{
    public function handle(?int $days = null): int
    {
        $days ??= (int) config('retention.notification_logs_days', 365);

        return ChunkedDelete::olderThan('notification_logs', 'created_at', now()->subDays($days));
    }
}
