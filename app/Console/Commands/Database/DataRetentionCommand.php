<?php

declare(strict_types=1);

namespace App\Console\Commands\Database;

use App\Domain\Catalog\Actions\RollUpRecommendationEvents;
use App\Domain\Notification\Actions\PruneNotificationLogs;
use App\Domain\Payment\Actions\RedactWebhookReceipts;
use App\Domain\Tracking\Actions\PruneTrackingEvents;
use Illuminate\Console\Command;

/**
 * Nightly data retention (audit A-4/D-18; owner decision 2026-12-21; config/retention.php;
 * DATABASE-DESIGN §14): delete old shop events and message logs, roll old
 * recommendation events up into daily counts, blank old webhook bodies. Each step is chunked.
 */
final class DataRetentionCommand extends Command
{
    protected $signature = 'toymart:data:retention';

    protected $description = 'Apply the retention policy to tracking events, recommendation events, notification logs and webhook bodies';

    public function handle(
        PruneTrackingEvents $tracking,
        RollUpRecommendationEvents $recommendations,
        PruneNotificationLogs $notifications,
        RedactWebhookReceipts $webhooks,
    ): int {
        $this->info('Tracking events deleted: '.$tracking->handle());
        $rolled = $recommendations->handle();
        $this->info("Recommendation events rolled up: {$rolled['events']} over {$rolled['days']} day(s).");
        $this->info('Notification logs deleted: '.$notifications->handle());
        $this->info('Webhook receipts redacted: '.$webhooks->handle());

        return self::SUCCESS;
    }
}
