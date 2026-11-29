<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Queries;

use App\Domain\Inbox\Enums\BroadcastRecipientStatus;
use App\Domain\Inbox\Enums\BroadcastSkipReason;
use App\Domain\Inbox\Models\InboxBroadcastRecipient;
use Illuminate\Support\Facades\DB;

/**
 * Per-broadcast counts (F9), for the list and the detail: recipients by status, skips by reason, and the
 * chats that replied within 24 hours / whose linked customer ordered within 7 days (stamped by the runner).
 * Counts only — no money (rule 1).
 *
 * @phpstan-type BroadcastCounts array{recipients: int, queued: int, sent: int, skipped: int, failed: int, replied: int, ordered: int, skipped_by_reason: array<string, int>}
 */
final class BroadcastStats
{
    /**
     * @param  list<int>  $ids
     * @return array<int, BroadcastCounts>
     */
    public function for(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = self::empty();
        }
        if ($ids === []) {
            return $out;
        }

        InboxBroadcastRecipient::query()
            ->whereIn('broadcast_id', $ids)
            ->groupBy('broadcast_id', 'status', 'skip_reason')
            ->select(['broadcast_id', 'status', 'skip_reason', DB::raw('count(*) as n'), DB::raw('count(replied_at) as replied'), DB::raw('count(ordered_at) as ordered')])
            ->toBase()
            ->get()
            ->each(static function (object $row) use (&$out): void {
                $id = (int) ($row->broadcast_id ?? 0);
                $n = (int) ($row->n ?? 0);
                $status = is_string($row->status ?? null) ? $row->status : '';
                if (! isset($out[$id]) || ! in_array($status, ['queued', 'sent', 'skipped', 'failed'], true)) {
                    return;
                }
                $out[$id]['recipients'] += $n;
                $out[$id][$status] += $n;
                $out[$id]['replied'] += (int) ($row->replied ?? 0);
                $out[$id]['ordered'] += (int) ($row->ordered ?? 0);
                $reason = $row->skip_reason ?? null;
                if ($status === BroadcastRecipientStatus::Skipped->value && is_string($reason) && isset($out[$id]['skipped_by_reason'][$reason])) {
                    $out[$id]['skipped_by_reason'][$reason] += $n;
                }
            });

        return $out;
    }

    /** @return BroadcastCounts */
    public static function empty(): array
    {
        return [
            'recipients' => 0, 'queued' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0, 'replied' => 0, 'ordered' => 0,
            'skipped_by_reason' => array_fill_keys(BroadcastSkipReason::values(), 0),
        ];
    }
}
