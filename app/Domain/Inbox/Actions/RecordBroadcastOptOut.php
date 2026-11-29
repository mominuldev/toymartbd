<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Support\ReplyText;

/**
 * A customer replied STOP (F9 opt-out): the whole message, normalised by {@see ReplyText::key()} — so
 * "STOP", "Stop!", "stop" and "বন্ধ" all count — stamps `broadcasts_opted_out_at` on the conversation, once.
 * From then on every broadcast leaves the chat out (`opted_out`). It only stops broadcasts: replies,
 * welcomes and follow-ups are not affected. One conditional UPDATE; no transaction needed.
 */
final class RecordBroadcastOptOut
{
    /** Normalised keys that mean "stop these". */
    public const array WORDS = ['stop', 'বন্ধ'];

    public static function isStop(?string $text): bool
    {
        return $text !== null && in_array(ReplyText::key($text), self::WORDS, true);
    }

    public function handle(int $conversationId, int $messageId): bool
    {
        $message = ConversationMessage::query()->find($messageId, ['id', 'conversation_id', 'direction', 'body']);
        if ($message === null || $message->conversation_id !== $conversationId || $message->direction !== MessageDirection::In || ! self::isStop($message->body)) {
            return false;
        }

        return Conversation::query()
            ->whereKey($conversationId)
            ->whereNull('broadcasts_opted_out_at')
            ->update(['broadcasts_opted_out_at' => now(), 'updated_at' => now()]) > 0;
    }
}
