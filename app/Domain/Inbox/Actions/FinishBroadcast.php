<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\BroadcastRecipientStatus;
use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Models\InboxBroadcastRecipient;

/**
 * Marks a sending broadcast `sent` once no recipient is waiting for its turn (every row written or skipped)
 * (F9). One conditional UPDATE: a cancelled broadcast is never turned back into sent. Called after each
 * chunk and, as a safety net, by the runner.
 */
final class FinishBroadcast
{
    public function handle(int $broadcastId): bool
    {
        $waiting = InboxBroadcastRecipient::query()
            ->where('broadcast_id', $broadcastId)
            ->where('status', BroadcastRecipientStatus::Queued->value)
            ->whereNull('written_at')
            ->exists();
        if ($waiting) {
            return false;
        }

        return InboxBroadcast::query()
            ->whereKey($broadcastId)
            ->where('status', BroadcastStatus::Sending->value)
            ->update(['status' => BroadcastStatus::Sent->value, 'finished_at' => now(), 'updated_at' => now()]) > 0;
    }
}
