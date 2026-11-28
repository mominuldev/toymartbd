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

/** Undo of {@see MarkNotCustomer}: the chat is a customer's again. Idempotent. */
final readonly class UnmarkNotCustomer
{
    public function handle(Conversation $conversation, User $by): Conversation
    {
        return DB::transaction(function () use ($conversation, $by): Conversation {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if (! $locked->isNotCustomer()) {
                return $locked;
            }

            $locked->not_customer_at = null;
            $locked->not_customer_by = null;
            $locked->save();

            ConversationMessage::query()->create([
                'conversation_id' => $locked->id,
                'channel' => $locked->channel,
                'direction' => MessageDirection::Out,
                'kind' => MessageKind::System,
                'system_event' => SystemEvent::CustomerAgain,
                'sender_user_id' => $by->id,
                'meta' => ['by' => $by->name],
            ]);

            return $locked;
        });
    }
}
