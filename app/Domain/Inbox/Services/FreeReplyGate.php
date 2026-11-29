<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\Enums\AiMode;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\ReplyState;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;

/**
 * May a saved reply answer this conversation by itself now (F2)? Independent of the AI's own
 * switch — free answers work with the AI off — but it follows the chat's automation state:
 *
 *  - the reply state is `open` (never Messenger's HUMAN_AGENT tag, never a WhatsApp template);
 *  - staff have not switched automatic replies off in this chat (`ai_mode` off), taken it over
 *    (handover) or replied recently (the pause after a staff reply);
 *  - at most {@see AutoReplyGate::HOURLY_LIMIT} automatic replies — AI, free answers and follow-ups (F8) together — an hour.
 *    Broadcasts (F9) are not counted: they are owner-initiated, one per chat per broadcast, and their own
 *    "skip anyone messaged by a broadcast in the last …" rule limits them; counting them would let a
 *    broadcast silence the free answers to the very replies it invites.
 */
final readonly class FreeReplyGate
{
    public function __construct(private ReplyWindow $window) {}

    public function mayAnswer(Conversation $conversation): bool
    {
        return $this->stillAllowed($conversation) && ! self::overHourlyLimit($conversation);
    }

    /**
     * Everything but the hourly limit — what a queued free answer is checked against again just
     * before it goes (it counts towards the limit itself).
     */
    public function stillAllowed(Conversation $conversation): bool
    {
        return $this->window->for($conversation)->state === ReplyState::Open
            && $conversation->ai_mode !== AiMode::Off
            && $conversation->ai_handed_over_at === null
            && ($conversation->ai_paused_until === null || ! $conversation->ai_paused_until->isFuture());
    }

    public static function overHourlyLimit(Conversation $conversation): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::Out->value)
            ->whereIn('meta->author', ['ai', 'auto', 'follow_up'])
            ->where('created_at', '>=', now()->subHour())
            ->count() >= AutoReplyGate::HOURLY_LIMIT;
    }
}
