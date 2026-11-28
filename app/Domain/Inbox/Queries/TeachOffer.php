<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Queries;

use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\TriggerLines;
use App\Domain\Inbox\Support\CustomerBurst;
use App\Domain\Inbox\Support\TeachableText;

/**
 * After staff answered a chat with a saved reply (F4): should the composer offer to teach that
 * reply the customer's latest message as a line, so it answers by itself next time? Only for a
 * shared reply the viewer may manage, when the latest customer message is text, a teachable
 * question ({@see TeachableText}) and the line could be added as it is ({@see TriggerLines}) —
 * not already this reply's, not another reply's.
 */
final readonly class TeachOffer
{
    /** @return array{saved_reply_id: int, shortcut: string, text: string, auto_send: bool}|null */
    public function after(Conversation $conversation, SavedReply $reply, bool $mayManage): ?array
    {
        if (! $mayManage || ! $reply->isShared() || $reply->archived_at !== null) {
            return null;
        }
        $text = CustomerBurst::latestText($conversation);
        if ($text === null || TeachableText::key($text) === null) {
            return null;
        }
        $raw = TriggerLines::raw($text);
        if (TriggerLines::has($reply, $raw) || TriggerLines::problem($reply, $raw) !== null) {
            return null;
        }

        return ['saved_reply_id' => $reply->id, 'shortcut' => $reply->shortcut, 'text' => $raw, 'auto_send' => $reply->auto_send];
    }
}
