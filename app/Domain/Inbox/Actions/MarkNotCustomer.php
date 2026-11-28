<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\SystemEvent;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * F5 "Not a customer" (docs/_design/10-inbox-free-replies.md): a supplier, a courier rider, a
 * friend. The chat then gets no welcome ({@see SendWelcome}), no follow-ups and no Waiting /
 * nav-badge count, but stays in Open, Done and Unread. Nothing else changes: Needs human, the
 * assignee and the AI switch stay as they are, so Undo ({@see UnmarkNotCustomer}) is exact.
 * Idempotent: marking a marked chat writes nothing.
 */
final readonly class MarkNotCustomer
{
    public function handle(Conversation $conversation, User $by): Conversation
    {
        return DB::transaction(function () use ($conversation, $by): Conversation {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if ($locked->isNotCustomer()) {
                return $locked;
            }

            $locked->not_customer_at = now();
            $locked->not_customer_by = $by->id;
            $locked->save();

            ConversationMessage::query()->create([
                'conversation_id' => $locked->id,
                'channel' => $locked->channel,
                'direction' => MessageDirection::Out,
                'kind' => MessageKind::System,
                'system_event' => SystemEvent::NotCustomer,
                'sender_user_id' => $by->id,
                'meta' => ['by' => $by->name],
            ]);

            return $locked;
        });
    }
}
