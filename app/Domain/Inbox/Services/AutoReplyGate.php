<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\Enums\AiMode;
use App\Domain\Inbox\Enums\AiState;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\ReplyState;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use Illuminate\Support\Carbon;

/**
 * May the AI answer this conversation now? ({@see AiState}). Checked when the reply is written,
 * again under the row lock when it is queued, and once more just before it is sent.
 *
 * Sending also needs the reply state `open`: the AI never uses Messenger's HUMAN_AGENT tag (it
 * is for human replies) and never sends a WhatsApp template.
 */
final readonly class AutoReplyGate
{
    /** At most this many AI replies per conversation per hour; past it, a person takes over. */
    public const int HOURLY_LIMIT = 20;

    public function __construct(private AutoReplySettings $settings, private ReplyWindow $window) {}

    public function state(Conversation $conversation, ?Carbon $now = null): AiState
    {
        $now ??= now();

        return match (true) {
            ! $this->settings->enabledFor($conversation->channel) => AiState::Unavailable,
            $conversation->ai_mode === AiMode::Off => AiState::Off,
            $conversation->ai_handed_over_at !== null => AiState::HandedOver,
            $conversation->ai_paused_until !== null && $conversation->ai_paused_until->isAfter($now) => AiState::Paused,
            default => AiState::Active,
        };
    }

    /** Active, and a plain reply may go now. */
    public function mayAnswer(Conversation $conversation): bool
    {
        return $this->state($conversation) === AiState::Active
            && $this->window->for($conversation)->state === ReplyState::Open;
    }

    /** Has the AI already sent (or queued) {@see self::HOURLY_LIMIT} replies in the last hour? */
    public function overHourlyLimit(Conversation $conversation): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::Out->value)
            ->where('meta->author', 'ai')
            ->where('created_at', '>=', now()->subHour())
            ->count() >= self::HOURLY_LIMIT;
    }

    /** An AI reply still waiting to go out (the admin's "typing" bubble). */
    public function typing(Conversation $conversation): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::Out->value)
            ->where('delivery_status', DeliveryStatus::Queued->value)
            ->where('meta->author', 'ai')
            ->exists();
    }
}
