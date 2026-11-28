<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\ReplyState;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Services\AutoReplyGate;
use App\Domain\Inbox\Services\ReplyWindow;
use Illuminate\Support\Facades\DB;

/**
 * Stores one AI-written reply as `queued` and sends it after `$delaySeconds` — the customer sees
 * the typing indicator meanwhile, never an instant answer. The message carries no AI label: on
 * the channel it is an ordinary reply from the shop. Internally `meta.author = ai` marks it (the
 * admin shows it as the AI's), with the model, confidence and language.
 *
 * Idempotent on the customer message it answers (`meta.ai_for`): a retried job never queues a
 * second reply. Refuses (returns null) when a newer customer message arrived meanwhile — the
 * newer message's own job answers the whole burst — or when the gate closed (staff replied,
 * switched the AI off, the window closed). A holding message (`$holding`, sent on handover) only
 * needs the window open.
 */
final readonly class QueueAiReply
{
    public function __construct(private AutoReplyGate $gate, private ReplyWindow $window) {}

    /** @param  array{model?: string, confidence?: int, language?: string}  $meta */
    public function handle(Conversation $conversation, int $inboundMessageId, string $body, array $meta, int $delaySeconds, bool $holding = false): ?ConversationMessage
    {
        $message = DB::transaction(function () use ($conversation, $inboundMessageId, $body, $meta, $holding): ?ConversationMessage {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);

            $open = $this->window->for($locked)->state === ReplyState::Open;
            if (! $open || (! $holding && (! $this->gate->mayAnswer($locked) || $this->superseded($locked, $inboundMessageId)))) {
                return null;
            }

            $already = ConversationMessage::query()
                ->where('conversation_id', $locked->id)
                ->where('meta->author', 'ai')
                ->where('meta->ai_for', $inboundMessageId)
                ->exists();
            if ($already) {
                return null;
            }

            return ConversationMessage::query()->create([
                'conversation_id' => $locked->id,
                'channel' => $locked->channel,
                'direction' => MessageDirection::Out,
                'kind' => MessageKind::Text,
                'body' => $body,
                'meta' => ['author' => 'ai', 'ai_for' => $inboundMessageId, 'holding' => $holding] + $meta,
                'delivery_status' => DeliveryStatus::Queued,
            ]);
        });

        if ($message !== null) {
            SendInboxMessage::dispatch($message->id)->delay(now()->addSeconds(max(0, $delaySeconds)));
        }

        return $message;
    }

    /** A newer customer message, or a staff reply, came after the one being answered. */
    public function superseded(Conversation $conversation, int $inboundMessageId): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '>', $inboundMessageId)
            ->whereIn('kind', MessageKind::sentValues())
            ->where(static fn ($q) => $q->where('direction', MessageDirection::In->value)->orWhereNotNull('sender_user_id'))
            ->exists();
    }
}
