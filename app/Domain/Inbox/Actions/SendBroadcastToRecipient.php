<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\BroadcastRecipientStatus;
use App\Domain\Inbox\Enums\BroadcastSkipReason;
use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Models\InboxBroadcastRecipient;
use App\Domain\Inbox\Services\BroadcastAudience;
use App\Domain\Inbox\Services\BroadcastWriter;
use App\Domain\Inbox\Services\SavedReplyRenderer;
use Illuminate\Support\Facades\DB;

/**
 * One recipient's turn in a sending broadcast (F9), run by {@see \App\Domain\Inbox\Jobs\SendBroadcastChunk}.
 * Everything is checked again now, per recipient — minutes may have passed since the start:
 *
 *  - the broadcast is still `sending` (cancelled → `skipped · cancelled`);
 *  - {@see BroadcastAudience::sendBlocker()}: not a customer, the window not `open` or past 23 hours,
 *    automatic messages off / handed over / paused;
 *  - the saved reply is still shared and not archived, and fills in for this chat (`reply_not_ready`).
 *
 * The messages are written under the recipient's and the conversation's row locks, idempotent on the
 * recipient row (`written_at`), then queued after commit (rule 4). Returns true when written.
 */
final readonly class SendBroadcastToRecipient
{
    public function __construct(
        private BroadcastAudience $audience,
        private SavedReplyRenderer $renderer,
        private BroadcastWriter $writer,
    ) {}

    public function handle(InboxBroadcastRecipient $recipient): bool
    {
        if ($recipient->status !== BroadcastRecipientStatus::Queued || $recipient->written_at !== null) {
            return false;
        }
        $broadcast = $recipient->broadcast;
        $conversation = $recipient->conversation;
        if ($broadcast->status !== BroadcastStatus::Sending) {
            if ($broadcast->status === BroadcastStatus::Cancelled) {
                self::skip($recipient, BroadcastSkipReason::Cancelled);
            }

            return false;
        }
        $blocker = $this->audience->sendBlocker($conversation);
        if ($blocker !== null) {
            self::skip($recipient, $blocker);

            return false;
        }
        $reply = BroadcastAudience::usableReply($broadcast->saved_reply_id);
        $rendered = $reply === null ? null : $this->renderer->render($reply, $conversation);
        if ($reply === null || $rendered === null || ! $rendered->ready()) {
            self::skip($recipient, BroadcastSkipReason::ReplyNotReady);

            return false;
        }

        $messages = DB::transaction(function () use ($recipient, $reply, $rendered): ?array {
            /** @var InboxBroadcastRecipient $row */
            $row = InboxBroadcastRecipient::query()->lockForUpdate()->findOrFail($recipient->id);
            /** @var InboxBroadcast $broadcast */
            $broadcast = InboxBroadcast::query()->sharedLock()->findOrFail($row->broadcast_id);
            /** @var Conversation $locked */
            $locked = Conversation::query()->with('customer')->lockForUpdate()->findOrFail($row->conversation_id);
            if ($row->status !== BroadcastRecipientStatus::Queued || $row->written_at !== null || $broadcast->status !== BroadcastStatus::Sending) {
                return null;
            }
            $blocker = $this->audience->sendBlocker($locked);
            if ($blocker !== null) {
                $row->forceFill(['status' => BroadcastRecipientStatus::Skipped, 'skip_reason' => $blocker])->save();

                return null;
            }
            $written = $this->writer->write($locked, $broadcast, $reply, $rendered, false);
            if ($written === []) {
                $row->forceFill(['status' => BroadcastRecipientStatus::Skipped, 'skip_reason' => BroadcastSkipReason::ReplyNotReady])->save();

                return null;
            }
            $row->forceFill(['written_at' => now(), 'message_ids' => array_map(static fn ($m): int => $m->id, $written)])->save();

            return $written;
        });

        if ($messages === null) {
            return false;
        }
        BroadcastWriter::dispatch($messages);

        return true;
    }

    private static function skip(InboxBroadcastRecipient $recipient, BroadcastSkipReason $reason): void
    {
        InboxBroadcastRecipient::query()
            ->whereKey($recipient->id)
            ->where('status', BroadcastRecipientStatus::Queued->value)
            ->whereNull('written_at')
            ->update(['status' => BroadcastRecipientStatus::Skipped->value, 'skip_reason' => $reason->value, 'updated_at' => now()]);
    }
}
