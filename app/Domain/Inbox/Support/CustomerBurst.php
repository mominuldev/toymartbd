<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;

/**
 * The customer's latest burst (F4): their text messages since our last sent reply — a welcome
 * (F3) does not count as a reply — oldest first, at most {@see self::MAX}. Photos and voice notes
 * are skipped, not refused: this feeds suggestions, not an automatic answer.
 */
final class CustomerBurst
{
    public const int MAX = 6;

    /** @return list<string> */
    public static function texts(Conversation $conversation): array
    {
        $since = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::Out->value)
            ->whereIn('kind', MessageKind::sentValues())
            ->where(static fn ($q) => $q->whereNull('meta->author')->orWhere('meta->author', '!=', 'welcome'))
            ->max('id');

        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::In->value)
            ->where('kind', MessageKind::Text->value)
            ->where('id', '>', is_numeric($since) ? (int) $since : 0)
            ->whereNotNull('body')
            ->orderByDesc('id')
            ->limit(self::MAX)
            ->pluck('body')
            ->reverse()
            ->map(static fn (mixed $b): string => (string) $b)
            ->values()
            ->all();
    }

    /** The customer's latest message when it is text, else null. */
    public static function latestText(Conversation $conversation): ?string
    {
        $last = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::In->value)
            ->orderByDesc('id')
            ->first(['id', 'kind', 'body']);

        return $last instanceof ConversationMessage && $last->kind === MessageKind::Text && is_string($last->body) && trim($last->body) !== ''
            ? $last->body
            : null;
    }
}
