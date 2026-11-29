<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\Models\InboxFollowUp;
use App\Domain\Inbox\Services\FollowUpJudge;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One visit's follow-up plan (F8). Counts and times only — no message text, no phone (rule 20). Times
 * are ISO 8601; the admin shows them in Dhaka time.
 *
 * @property InboxFollowUp $resource
 */
#[SchemaName('InboxFollowUp')]
final class InboxFollowUpResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $f = $this->resource;
        $c = $f->conversation;

        return [
            'id' => $f->id,
            /** @var array{id: int, contact_name: string|null, channel: 'whatsapp'|'messenger'|'live_chat'|'web_form'|'instagram'} */
            'conversation' => ['id' => $c->id, 'contact_name' => $c->contact_name, 'channel' => $c->channel->value],
            /** @var 'hot'|'warm'|'none' */
            'temperature' => $f->temperature->value,
            /** @var 'watching'|'planned'|'sent'|'replied'|'skipped'|'cancelled' */
            'status' => $f->status->value,
            /** @var int Reminders sent so far (0–2). */
            'step' => $f->step,
            /** @var 'teammate_has_chat'|'ordered'|'said_no'|'not_customer'|'automation_off'|'window_closing'|'reply_not_ready'|'channel_off'|'disabled'|null */
            'skip_reason' => $f->skip_reason?->value,
            /** @var string */
            'visit_started_at' => $f->visit_started_at->toIso8601String(),
            /** @var string The customer's last message. */
            'inbound_at' => $f->inbound_at->toIso8601String(),
            /** @var string When it is judged (watching) — 3 hours after the customer's last message. */
            'judge_at' => $f->inbound_at->copy()->addHours(FollowUpJudge::JUDGE_AFTER_HOURS)->toIso8601String(),
            /** @var string|null */
            'judged_at' => $f->judged_at?->toIso8601String(),
            /** @var string|null The next reminder (planned). */
            'next_due_at' => $f->next_due_at?->toIso8601String(),
            /** @var string|null */
            'last_sent_at' => $f->last_sent_at?->toIso8601String(),
            /** @var string|null */
            'replied_at' => $f->replied_at?->toIso8601String(),
            /** @var string|null */
            'ordered_at' => $f->ordered_at?->toIso8601String(),
        ];
    }
}
