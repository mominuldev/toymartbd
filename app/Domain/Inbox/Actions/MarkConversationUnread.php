<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Models\Conversation;

/**
 * F5 "Mark unread" (U): puts the chat back in Unread for later. The unread count becomes at least
 * 1 — a higher count stays. One update, no transaction, like {@see MarkConversationRead}.
 */
final readonly class MarkConversationUnread
{
    public function handle(Conversation $conversation): Conversation
    {
        if ($conversation->unread_count < 1) {
            $conversation->unread_count = 1;
            $conversation->save();
        }

        return $conversation;
    }
}
