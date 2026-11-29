<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\BroadcastRecipientStatus;
use App\Domain\Inbox\Enums\BroadcastSkipReason;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxBroadcastRecipient;
use Illuminate\Database\Eloquent\Builder;

/**
 * Settles a broadcast recipient from the send job (F9; {@see \App\Domain\Inbox\Jobs\SendInboxMessage}): its
 * first message `sent`, withdrawn (`skipped` with the reason) or `failed`. Only a `queued` row moves, in one
 * conditional UPDATE each (no transaction needed), so a recipient with a text and product cards is settled
 * by whichever message is decided first and a later one cannot undo a `sent`. A test message has no
 * recipient row and is ignored.
 */
final class RecordBroadcastDelivery
{
    public function sent(ConversationMessage $message): void
    {
        self::queued($message)?->update(['status' => BroadcastRecipientStatus::Sent->value, 'sent_at' => now(), 'updated_at' => now()]);
    }

    public function withdrawn(ConversationMessage $message, BroadcastSkipReason $reason): void
    {
        self::queued($message)?->update(['status' => BroadcastRecipientStatus::Skipped->value, 'skip_reason' => $reason->value, 'updated_at' => now()]);
    }

    public function failed(ConversationMessage $message): void
    {
        self::queued($message)?->update(['status' => BroadcastRecipientStatus::Failed->value, 'updated_at' => now()]);
    }

    /** @return Builder<InboxBroadcastRecipient>|null */
    private static function queued(ConversationMessage $message): ?Builder
    {
        $meta = $message->meta ?? [];
        $id = $meta['broadcast_id'] ?? null;
        if (($meta['author'] ?? null) !== 'broadcast' || ($meta['test'] ?? false) === true || ! is_int($id)) {
            return null;
        }

        return InboxBroadcastRecipient::query()
            ->where('broadcast_id', $id)
            ->where('conversation_id', $message->conversation_id)
            ->where('status', BroadcastRecipientStatus::Queued->value);
    }
}
