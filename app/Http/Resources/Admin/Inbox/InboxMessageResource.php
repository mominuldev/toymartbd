<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\Models\ConversationMessage;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One line of a thread. `kind`: text (a real message), template (an approved WhatsApp
 * template we sent — `body` is our rendering of it, `template` names it), note (internal — never sent) or
 * system (`system_event` with `meta.assignee`/`meta.by` names; the admin translates it).
 * `delivery_status` only on our outbound text. `unsupported_type` names a non-text inbound
 * message (image, audio…) the inbox cannot show yet.
 *
 * `author`: `customer`, `staff`, `ai` (the AI auto-reply wrote it — the customer sees an ordinary
 * reply, no label), `auto` (a saved reply answered by itself, free — F2; `auto` names it) or `system`. `ai` carries the AI's confidence and whether it was the handover
 * holding line; while an AI reply is `queued` the admin shows it as "typing…". `reason` (handover
 * system line) and `until` (pause system line) explain AI timeline lines.
 *
 * @property ConversationMessage $resource
 */
#[SchemaName('InboxMessage')]
final class InboxMessageResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $m = $this->resource;
        $meta = $m->meta ?? [];
        $at = $m->provider_sent_at ?? $m->created_at;

        return [
            'id' => $m->id,
            /** @var 'in'|'out' */
            'direction' => $m->direction->value,
            /** @var 'text'|'template'|'note'|'system' */
            'kind' => $m->kind->value,
            /** @var string|null */
            'body' => $m->body,
            /** @var 'customer'|'staff'|'ai'|'auto'|'system' */
            'author' => match (true) {
                $m->direction->value === 'in' => 'customer',
                ($meta['author'] ?? null) === 'ai' => 'ai',
                ($meta['author'] ?? null) === 'auto' => 'auto',
                $m->kind->value === 'system' => 'system',
                default => 'staff',
            },
            /** @var array{confidence: int|null, holding: bool}|null */
            'ai' => ($meta['author'] ?? null) === 'ai' ? [
                'confidence' => is_int($meta['confidence'] ?? null) ? $meta['confidence'] : null,
                'holding' => ($meta['holding'] ?? false) === true,
            ] : null,
            /** @var array{saved_reply_id: int, shortcut: string, match: 'exact'|'words', trigger: string}|null The saved reply that answered by itself (author `auto`). */
            'auto' => ($meta['author'] ?? null) === 'auto' ? [
                'saved_reply_id' => is_int($meta['saved_reply_id'] ?? null) ? $meta['saved_reply_id'] : 0,
                'shortcut' => is_string($meta['shortcut'] ?? null) ? $meta['shortcut'] : '',
                'match' => ($meta['match'] ?? null) === 'words' ? 'words' : 'exact',
                'trigger' => is_string($meta['trigger'] ?? null) ? $meta['trigger'] : '',
            ] : null,
            /** @var string|null Handover reason code (system line `ai_handed_over`). */
            'reason' => is_string($meta['reason'] ?? null) ? $meta['reason'] : null,
            /** @var string|null Pause end (system line `ai_paused`). */
            'until' => is_string($meta['until'] ?? null) ? $meta['until'] : null,
            /** @var 'assigned'|'unassigned'|'resolved'|'reopened'|'ai_handed_over'|'ai_paused'|'ai_handed_back'|'ai_turned_off'|'ai_turned_on'|null */
            'system_event' => $m->system_event?->value,
            /** @var string|null Who was assigned (system line). */
            'assignee_name' => is_string($meta['assignee'] ?? null) ? $meta['assignee'] : null,
            /** @var string|null Who did it: a staff name, or `customer` for an automatic reopen. */
            'actor' => is_string($meta['by'] ?? null) ? $meta['by'] : null,
            /** @var string|null */
            'unsupported_type' => is_string($meta['type'] ?? null) ? $meta['type'] : null,
            /** @var array{name: string, language: string}|null Meta's template name and language code (kind `template`). */
            'template' => is_string($meta['template'] ?? null) && is_string($meta['language'] ?? null) ? ['name' => $meta['template'], 'language' => $meta['language']] : null,
            /** @var 'HUMAN_AGENT'|null The Messenger message tag the reply went (or goes) with. */
            'tag' => is_string($meta['tag'] ?? null) ? $meta['tag'] : null,
            /** @var array{id: int, name: string}|null */
            'sender' => $m->sender === null ? null : ['id' => $m->sender->id, 'name' => $m->sender->name],
            /** @var 'queued'|'sent'|'delivered'|'read'|'failed'|null */
            'delivery_status' => $m->delivery_status?->value,
            /** @var string|null `outside_window`, `not_configured`, `transport`, `template_unavailable`, `template_not_allowed`, `provider_error:{code}` */
            'failure_code' => $m->failure_code,
            /** @var string|null */
            'failure_reason' => $m->failure_reason,
            /** @var string|null When it was written (inbound: the provider's timestamp). */
            'at' => $at?->toIso8601String(),
            /** @var string|null */
            'read_at' => $m->read_at?->toIso8601String(),
        ];
    }
}
