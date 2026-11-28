<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\AiMode;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\SystemEvent;
use App\Domain\Inbox\Events\CustomerMessageReceived;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The chat header's AI controls (Figma B · 46): turn the AI off or on for this thread, or hand a
 * paused / handed-over thread back to it. Each writes a system line. Handing back (or turning on)
 * while the customer's last message is unanswered lets the AI answer it now.
 */
final readonly class SetConversationAi
{
    public function mode(Conversation $conversation, AiMode $mode, User $by): Conversation
    {
        return DB::transaction(function () use ($conversation, $mode, $by): Conversation {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if ($locked->ai_mode === $mode) {
                return $locked;
            }

            $locked->ai_mode = $mode;
            if ($mode === AiMode::Auto) {
                $locked->ai_paused_until = null;
                $locked->ai_handed_over_at = null;
                $locked->ai_handover_reason = null;
            }
            $locked->save();
            $this->line($locked, $mode === AiMode::Off ? SystemEvent::AiTurnedOff : SystemEvent::AiTurnedOn, $by);
            if ($mode === AiMode::Auto) {
                $this->answerPending($locked);
            }

            return $locked;
        });
    }

    public function handBack(Conversation $conversation, User $by): Conversation
    {
        return DB::transaction(function () use ($conversation, $by): Conversation {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);

            $locked->ai_mode = AiMode::Auto;
            $locked->ai_paused_until = null;
            $locked->ai_handed_over_at = null;
            $locked->ai_handover_reason = null;
            $locked->save();
            $this->line($locked, SystemEvent::AiHandedBack, $by);
            $this->answerPending($locked);

            return $locked;
        });
    }

    private function line(Conversation $conversation, SystemEvent $event, User $by): void
    {
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'channel' => $conversation->channel,
            'direction' => MessageDirection::Out,
            'kind' => MessageKind::System,
            'system_event' => $event,
            'sender_user_id' => $by->id,
            'meta' => ['by' => $by->name],
        ]);
    }

    /** The customer spoke last → let the AI answer that message (after commit). */
    private function answerPending(Conversation $conversation): void
    {
        $last = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->whereIn('kind', MessageKind::sentValues())
            ->orderByDesc('id')
            ->first(['id', 'direction']);

        if ($last !== null && $last->direction === MessageDirection::In) {
            event(new CustomerMessageReceived($conversation->id, $last->id));
        }
    }
}
