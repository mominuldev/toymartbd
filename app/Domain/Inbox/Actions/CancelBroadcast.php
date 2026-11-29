<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\BroadcastRecipientStatus;
use App\Domain\Inbox\Enums\BroadcastSkipReason;
use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Exceptions\BroadcastNotAllowed;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Models\InboxBroadcastRecipient;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a scheduled or sending broadcast (F9; 409 `not_cancellable` otherwise). Every recipient whose
 * messages were not written yet is `skipped · cancelled`; a chunk that runs later finds the broadcast
 * cancelled and writes nothing, and a message already queued is withdrawn by
 * {@see \App\Domain\Inbox\Jobs\SendInboxMessage} when its turn comes. What already left stays sent.
 */
final readonly class CancelBroadcast
{
    public function handle(InboxBroadcast $broadcast, ?int $userId): InboxBroadcast
    {
        return DB::transaction(function () use ($broadcast, $userId): InboxBroadcast {
            /** @var InboxBroadcast $row */
            $row = InboxBroadcast::query()->lockForUpdate()->findOrFail($broadcast->id);
            if (! in_array($row->status, [BroadcastStatus::Scheduled, BroadcastStatus::Sending], true)) {
                throw BroadcastNotAllowed::because('not_cancellable');
            }
            InboxBroadcastRecipient::query()
                ->where('broadcast_id', $row->id)
                ->where('status', BroadcastRecipientStatus::Queued->value)
                ->whereNull('written_at')
                ->update(['status' => BroadcastRecipientStatus::Skipped->value, 'skip_reason' => BroadcastSkipReason::Cancelled->value, 'updated_at' => now()]);
            $row->forceFill([
                'status' => BroadcastStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $userId,
                'finished_at' => $row->started_at !== null ? now() : null,
            ])->save();

            return $row;
        });
    }
}
