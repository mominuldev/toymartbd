<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Events\InboxConversationChanged;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\LiveChatSession;

/**
 * The visitor's widget fetched shop messages: they are `delivered` (the live-chat equivalent of a
 * provider's delivery receipt), and the visitor counts as seen just now. Forward only — `sent` →
 * `delivered`, never back. One signal to the admin when anything moved.
 */
final readonly class MarkLiveChatDelivered
{
    /** Presence is written at most this often by polling alone. */
    private const int SEEN_EVERY_SECONDS = 15;

    /** @param  list<int>  $messageIds */
    public function handle(LiveChatSession $session, array $messageIds): void
    {
        $moved = 0;
        if ($messageIds !== [] && $session->conversation_id !== null) {
            $moved = ConversationMessage::query()
                ->where('conversation_id', $session->conversation_id)
                ->whereIn('id', $messageIds)
                ->where('delivery_status', DeliveryStatus::Sent->value)
                ->update(['delivery_status' => DeliveryStatus::Delivered->value, 'delivered_at' => now(), 'updated_at' => now()]);
        }

        $wasOnline = $session->isOnline();
        if ($session->left_at !== null || $session->last_seen_at === null || $session->last_seen_at->isBefore(now()->subSeconds(self::SEEN_EVERY_SECONDS))) {
            $session->left_at = null;
            $session->last_seen_at = now();
            $session->expires_at = now()->addDays(LiveChatSession::LIFETIME_DAYS);
            $session->save();
        }

        if ($session->conversation_id !== null && ($moved > 0 || ! $wasOnline)) {
            event(new InboxConversationChanged($session->conversation_id));
        }
    }
}
