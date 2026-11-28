<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Queries;

use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\FollowUpStatus;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxFollowUp;

/**
 * Inbox › Follow-ups KPI tiles (F8). Counts only — no money (rule 1). A rolling 14 days, not a Dhaka
 * date bucket, so rule 11 does not come into it.
 *
 *  - `watching`: visits waiting to be judged; `planned`: reminders waiting to go;
 *  - `sent`: reminders that left in the last 14 days (a reminder with product cards counts once);
 *  - `replied`: plans ended by the customer writing after a reminder;
 *  - `ordered`: visits whose linked customer ordered after a reminder. Only a chat linked to a customer
 *    can show an order, so this undercounts Messenger.
 *
 * @phpstan-type FollowUpCounts array{watching: int, planned: int, sent: int, replied: int, ordered: int, days: int}
 */
final class FollowUpStats
{
    public const int DAYS = 14;

    /** @return FollowUpCounts */
    public function counts(): array
    {
        $since = now()->subDays(self::DAYS);
        $sent = ConversationMessage::query()
            ->where('meta->author', 'follow_up')
            ->whereIn('delivery_status', [DeliveryStatus::Sent->value, DeliveryStatus::Delivered->value, DeliveryStatus::Read->value])
            ->where('sent_at', '>=', $since)
            ->pluck('meta')
            ->map(static fn (mixed $m): string => is_array($m) ? ((is_int($m['follow_up_id'] ?? null) ? $m['follow_up_id'] : 0).':'.(is_int($m['step'] ?? null) ? $m['step'] : 0)) : '')
            ->unique()
            ->count();

        return [
            'watching' => InboxFollowUp::query()->where('status', FollowUpStatus::Watching->value)->count(),
            'planned' => InboxFollowUp::query()->where('status', FollowUpStatus::Planned->value)->count(),
            'sent' => $sent,
            'replied' => InboxFollowUp::query()->where('status', FollowUpStatus::Replied->value)->where('replied_at', '>=', $since)->count(),
            'ordered' => InboxFollowUp::query()->where('step', '>', 0)->where('ordered_at', '>=', $since)->count(),
            'days' => self::DAYS,
        ];
    }
}
