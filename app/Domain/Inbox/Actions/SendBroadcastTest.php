<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Enums\ReplyState;
use App\Domain\Inbox\Exceptions\BroadcastNotAllowed;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Services\BroadcastAudience;
use App\Domain\Inbox\Services\BroadcastWriter;
use App\Domain\Inbox\Services\ReplyWindow;
use App\Domain\Inbox\Services\SavedReplyRenderer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Send a test" (F9): the broadcast's saved reply, filled in for ONE chat the staff member picked, sent as a
 * normal automatic message marked `test` — before anything can go to the audience. The chat must be on a
 * broadcast channel with its 24-hour window `open` (409 otherwise); the reply must still be shared and not
 * archived, with every blank and product filled for that chat (422). The audience rules are not applied: the
 * picked chat is usually the shop's own. A test can be sent from a draft or a scheduled broadcast. Stamps
 * `tested_at`, which unlocks Send now and Schedule. Queued after commit (rule 4).
 */
final readonly class SendBroadcastTest
{
    public function __construct(
        private SavedReplyRenderer $renderer,
        private ReplyWindow $window,
        private BroadcastWriter $writer,
    ) {}

    /** @return list<ConversationMessage> */
    public function handle(InboxBroadcast $broadcast, Conversation $conversation, ?int $userId): array
    {
        if (! in_array($broadcast->status, [BroadcastStatus::Draft, BroadcastStatus::Scheduled], true)) {
            throw BroadcastNotAllowed::because('not_draft');
        }
        if (! in_array($conversation->channel, BroadcastAudience::channels(), true)) {
            throw BroadcastNotAllowed::because('test_channel');
        }
        if ($this->window->for($conversation)->state !== ReplyState::Open) {
            throw BroadcastNotAllowed::because('test_window');
        }
        $reply = BroadcastAudience::usableReply($broadcast->saved_reply_id);
        if ($reply === null) {
            throw ValidationException::withMessages(['saved_reply_id' => [self::trans('reply_unavailable')]]);
        }
        $rendered = $this->renderer->render($reply, $conversation);
        if (! $rendered->ready()) {
            throw ValidationException::withMessages(['conversation_id' => [self::trans('test_not_ready')]]);
        }

        $messages = DB::transaction(function () use ($broadcast, $conversation, $reply, $rendered, $userId): array {
            /** @var InboxBroadcast $row */
            $row = InboxBroadcast::query()->lockForUpdate()->findOrFail($broadcast->id);
            /** @var Conversation $locked */
            $locked = Conversation::query()->with('customer')->lockForUpdate()->findOrFail($conversation->id);
            if (! in_array($row->status, [BroadcastStatus::Draft, BroadcastStatus::Scheduled], true)) {
                throw BroadcastNotAllowed::because('not_draft');
            }
            $written = $this->writer->write($locked, $row, $reply, $rendered, true);
            $row->forceFill(['tested_at' => now(), 'tested_by' => $userId])->save();

            return $written;
        });

        BroadcastWriter::dispatch($messages);

        return $messages;
    }

    private static function trans(string $key): string
    {
        $message = __('inbox_broadcasts.'.$key);

        return is_string($message) ? $message : $key;
    }
}
