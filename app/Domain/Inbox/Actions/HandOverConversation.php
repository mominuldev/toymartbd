<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\HandoverReason;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\SystemEvent;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The AI stops and a person takes the thread: by the AI itself (unsure, the customer asked for a
 * person, a refund…) or by staff pressing Take over (`$by`). The thread goes to Needs human with a
 * system line naming the reason, and the AI stays silent until it is resolved or handed back.
 *
 * @return bool true when the thread was handed over now (false: it already was)
 */
final readonly class HandOverConversation
{
    public function handle(Conversation $conversation, HandoverReason $reason, ?User $by = null): bool
    {
        return DB::transaction(function () use ($conversation, $reason, $by): bool {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if ($locked->ai_handed_over_at !== null) {
                return false;
            }

            $locked->ai_handed_over_at = now();
            $locked->ai_handover_reason = $reason->value;
            $locked->needs_human = true;
            $locked->save();

            ConversationMessage::query()->create([
                'conversation_id' => $locked->id,
                'channel' => $locked->channel,
                'direction' => MessageDirection::Out,
                'kind' => MessageKind::System,
                'system_event' => SystemEvent::AiHandedOver,
                'sender_user_id' => $by?->id,
                'meta' => ['reason' => $reason->value, 'by' => $by?->name],
            ]);

            return true;
        });
    }
}
