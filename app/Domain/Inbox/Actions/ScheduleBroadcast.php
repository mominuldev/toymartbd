<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Exceptions\BroadcastNotAllowed;
use App\Domain\Inbox\Models\InboxBroadcast;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Schedule…" (F9): a draft — or an already scheduled broadcast, to move it — goes out at `$at` (entered as
 * Dhaka wall-clock time and stored UTC by the request). Only after a test landed (409 `not_tested`). The
 * runner (`toymart:inbox:broadcasts`, every minute) starts it then; the audience is resolved at that moment,
 * not now.
 */
final readonly class ScheduleBroadcast
{
    public function handle(InboxBroadcast $broadcast, Carbon $at, ?int $userId): InboxBroadcast
    {
        return DB::transaction(function () use ($broadcast, $at, $userId): InboxBroadcast {
            /** @var InboxBroadcast $row */
            $row = InboxBroadcast::query()->lockForUpdate()->findOrFail($broadcast->id);
            if (! in_array($row->status, [BroadcastStatus::Draft, BroadcastStatus::Scheduled], true)) {
                throw BroadcastNotAllowed::because('not_schedulable');
            }
            if ($row->tested_at === null) {
                throw BroadcastNotAllowed::because('not_tested');
            }
            $row->forceFill(['status' => BroadcastStatus::Scheduled, 'scheduled_at' => $at, 'updated_by' => $userId])->save();

            return $row;
        });
    }
}
