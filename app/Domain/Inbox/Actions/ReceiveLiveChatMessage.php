<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\LiveChatSession;
use Illuminate\Support\Facades\DB;

/**
 * A visitor's message from the storefront widget becomes an inbound `live_chat` message through the
 * same {@see IngestInboundMessage} every channel uses — so the conversation is created on the first
 * message, a resolved one reopens, `needs_human` is set, the customer is linked by the phone the
 * visitor gave (an unverified match), and the AI auto-reply hears {@see \App\Domain\Inbox\Events\CustomerMessageReceived}.
 *
 * IDEMPOTENT on the widget's `client_message_id`: the provider message id is
 * `lc:{session}:{client_message_id}`, unique per channel, so a retried send returns the message
 * already stored (`created: false`) and never a second copy.
 *
 * `$offline` marks the "leave a message" form used out of hours (`left_message_at`), so staff see
 * the visitor may need a call or WhatsApp back.
 */
final readonly class ReceiveLiveChatMessage
{
    public function __construct(private IngestInboundMessage $ingest) {}

    /** @return array{message: ConversationMessage, created: bool} */
    public function handle(LiveChatSession $session, string $clientMessageId, string $body, bool $offline = false): array
    {
        return DB::transaction(function () use ($session, $clientMessageId, $body, $offline): array {
            /** @var LiveChatSession $locked */
            $locked = LiveChatSession::query()->lockForUpdate()->findOrFail($session->id);
            $providerId = $locked->threadId().':'.strtolower($clientMessageId);

            $message = $this->ingest->handle(InboxChannel::LiveChat, new InboundMessage(
                threadId: $locked->threadId(),
                providerMessageId: $providerId,
                body: $body,
                sentAt: now(),
                contactName: $locked->visitor_name,
                phoneE164: $locked->visitor_phone,
            ));
            $created = $message !== null;
            $message ??= ConversationMessage::query()
                ->where('channel', InboxChannel::LiveChat->value)
                ->where('provider_message_id', $providerId)
                ->firstOrFail();

            $locked->conversation_id ??= $message->conversation_id;
            $locked->visitor_typing_until = null;
            $locked->left_at = null;
            $locked->last_seen_at = now();
            $locked->expires_at = now()->addDays(LiveChatSession::LIFETIME_DAYS);
            if ($offline) {
                $locked->left_message_at = now();
            }
            $locked->save();

            return ['message' => $message, 'created' => $created];
        });
    }
}
