<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Services\AutoReplyGate;
use App\Domain\Inbox\Services\ReplyWindow;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A row of the inbox list (Figma B · 22 left column). `needs_human` = the customer's latest
 * message still awaits a staff reply. `window` is Meta's 24-hour customer-service window:
 * `applies` false on live chat. `reply` is what staff may send now ({@see ReplyWindow}):
 * `open` (a normal reply), `human_agent` (Messenger 24 h – 7 days with the switch on — a
 * reply tagged HUMAN_AGENT), `template_only` (WhatsApp after the window — an approved
 * template via `POST …/template`), `closed` (nothing); `window_closes_at` is when that state
 * ends (or, once closed, when the last 24-hour window ended).
 *
 * `not_customer` (F5): staff marked the chat "Not a customer" — it is left out of Waiting and the
 * nav badge and gets no welcome or follow-ups. `last_inbound_at` dates the Waiting view's age chip.
 *
 * `ai` is the AI auto-reply in this chat: `state` (`unavailable` — off for the channel; `off` —
 * switched off here; `handed_over`; `paused` until `paused_until`; `active`), the chat's `mode`
 * switch, the handover reason and `typing` (an AI reply is waiting to go out — the customer sees
 * "typing…").
 *
 * @property Conversation $resource
 */
#[SchemaName('InboxConversation')]
final class InboxConversationResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $c = $this->resource;

        return [
            'id' => $c->id,
            /** @var 'whatsapp'|'messenger'|'live_chat'|'web_form'|'instagram' */
            'channel' => $c->channel->value,
            /** @var 'open'|'resolved' */
            'status' => $c->status->value,
            /** @var array{name: string|null, phone_masked: string|null, phone: string|null} Full phone only with customers.view_pii. */
            'contact' => InboxContact::for($c, $request),
            'customer_id' => $c->customer_id,
            /** @var array{id: int, name: string}|null */
            'assignee' => $c->assignee === null ? null : ['id' => $c->assignee->id, 'name' => $c->assignee->name],
            'needs_human' => $c->needs_human,
            'unread_count' => $c->unread_count,
            /** @var string|null */
            'last_message_at' => $c->last_message_at?->toIso8601String(),
            /** @var string|null */
            'last_message_preview' => $c->last_message_preview,
            /** @var 'in'|'out'|null */
            'last_message_direction' => $c->last_message_direction,
            /** @var string|null The customer's latest message — the Waiting view's "Waiting 2h" counts from it (F5). */
            'last_inbound_at' => $c->last_inbound_at?->toIso8601String(),
            /** Staff marked the chat "Not a customer" (F5): no welcome, follow-ups or Waiting count. */
            'not_customer' => $c->isNotCustomer(),
            /** @var array{applies: bool, open: bool, expires_at: string|null} */
            'window' => InboxContact::window($c),
            /** @var array{state: 'open'|'human_agent'|'template_only'|'closed', window_closes_at: string|null} */
            'reply' => InboxContact::reply($c, app(ReplyWindow::class)),
            /** @var array{state: 'unavailable'|'off'|'handed_over'|'paused'|'active', mode: 'auto'|'off', paused_until: string|null, handover_reason: string|null, typing: bool} */
            'ai' => self::ai($c),
            /**
             * Live chat only (null elsewhere): the visitor's presence and what they told us — see InboxVisitor.
             * The phone is masked without customers.view_pii; a matched customer is never verified.
             *
             * @var array{online: bool, typing: bool, last_seen_at: string|null, left_at: string|null, returning: bool, visits: int, device: 'mobile'|'tablet'|'desktop'|null, locale: 'bn'|'en', current_page: string|null, source: string|null, started_on: array{path: string|null, source: string|null}, pages: list<array{path: string, at: string}>, left_message_at: string|null, name: string|null, phone_masked: string|null, phone: string|null, customer: array{id: int, verified: false}|null}|null
             */
            'visitor' => InboxVisitor::for($c, $request),
        ];
    }

    /** @return array{state: string, mode: string, paused_until: string|null, handover_reason: string|null, typing: bool} */
    private static function ai(Conversation $c): array
    {
        $gate = app(AutoReplyGate::class);
        $state = $gate->state($c);

        return [
            'state' => $state->value,
            'mode' => $c->ai_mode->value,
            'paused_until' => $c->ai_paused_until?->toIso8601String(),
            'handover_reason' => $c->ai_handover_reason,
            'typing' => $gate->typing($c),
        ];
    }
}
