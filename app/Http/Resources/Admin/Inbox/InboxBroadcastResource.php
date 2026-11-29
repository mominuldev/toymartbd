<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Queries\BroadcastStats;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One broadcast to recent chatters (F9). Times are ISO 8601 (UTC); the admin shows them in Dhaka time.
 * `stats` are counts only. `can_send`: the viewer may edit, test, send, schedule and cancel it
 * (marketing.send_campaigns AND inbox.reply).
 *
 * @property InboxBroadcast $resource
 */
#[SchemaName('InboxBroadcast')]
final class InboxBroadcastResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $b = $this->resource;
        $audience = $b->audienceValues();
        $reply = $b->savedReply;
        $stats = $b->stats ?? BroadcastStats::empty();

        return [
            'id' => $b->id,
            /** @var string Staff only — never sent. */
            'name' => $b->name,
            /** @var 'draft'|'scheduled'|'sending'|'sent'|'cancelled' */
            'status' => $b->status->value,
            /** @var array{channels: list<'whatsapp'|'messenger'|'instagram'>, inbound_within_hours: int, interests: list<'hot'|'warm'|'none'>, bought_before: 'any'|'yes'|'no', skip_recent_hours: int} */
            'audience' => $audience,
            /** @var array{id: int, name: string, shortcut: string, usable: bool}|null The saved reply; `usable` = still shared and not archived. */
            'saved_reply' => $reply === null ? null : [
                'id' => $reply->id,
                'name' => $reply->name,
                'shortcut' => $reply->shortcut,
                'usable' => $reply->owner_user_id === null && $reply->archived_at === null,
            ],
            /** @var string|null A note for staff and the AI — no discount is created. */
            'offer_note' => $b->offer_note,
            /** @var string|null */
            'offer_valid_until' => $b->offer_valid_until?->toIso8601String(),
            /** @var string|null When a test landed; Send now and Schedule need one. */
            'tested_at' => $b->tested_at?->toIso8601String(),
            /** @var string|null */
            'scheduled_at' => $b->scheduled_at?->toIso8601String(),
            /** @var string|null */
            'started_at' => $b->started_at?->toIso8601String(),
            /** @var string|null */
            'finished_at' => $b->finished_at?->toIso8601String(),
            /** @var string|null */
            'cancelled_at' => $b->cancelled_at?->toIso8601String(),
            /** @var array{recipients: int, queued: int, sent: int, skipped: int, failed: int, replied: int, ordered: int, skipped_by_reason: array{not_customer: int, opted_out: int, automation_off: int, recently_broadcast: int, window_closed: int, reply_not_ready: int, cancelled: int}} `replied` = wrote back within 24 h; `ordered` = the linked customer ordered within 7 days. */
            'stats' => $stats,
            /** @var bool */
            'can_send' => (bool) $request->user()?->can('send', $b),
            /** @var string|null */
            'created_at' => $b->created_at?->toIso8601String(),
            /** @var string|null */
            'updated_at' => $b->updated_at?->toIso8601String(),
        ];
    }
}
