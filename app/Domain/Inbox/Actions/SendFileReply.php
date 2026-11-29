<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Exceptions\OutsideServiceWindow;
use App\Domain\Inbox\Exceptions\QuickReplyNotAllowed;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxMediaFile;
use App\Domain\Inbox\Services\ReplyWindow;
use App\Domain\Inbox\Support\ChatMedia;
use App\Models\User;

/**
 * A one-off photo, video or voice note attached in the composer (F1c) — uploaded through F1b's
 * `POST /inbox/saved-replies/media-files`, not kept in any saved reply. Refused with 409 BEFORE anything is
 * queued when this chat's channel cannot carry the file's format ({@see ChatMedia::accepts()}: a WebM voice
 * note on WhatsApp, an Ogg one on Instagram, anything on the web form) or the file is gone from the disk.
 *
 * Then the optional text goes first, as an ordinary reply, and the file as its own reply carrying
 * `meta.attachment {type, file_id}` with the text fallback as `body` — exactly like a saved reply's file
 * (F1b), so {@see \App\Domain\Inbox\Jobs\SendInboxMessage} and the drivers need nothing new. Each send
 * commits and queues its own job after commit through {@see SendReply} (window rule, AI pause; rule 4).
 */
final readonly class SendFileReply
{
    public function __construct(private SendReply $reply, private ReplyWindow $window) {}

    /** @return list<ConversationMessage> */
    public function handle(Conversation $conversation, User $by, InboxMediaFile $file, ?string $text): array
    {
        $type = $file->kind->value;
        if (! ChatMedia::accepts($conversation->channel, $type, $file->mime)) {
            throw QuickReplyNotAllowed::make(__('inbox.media.channel_refuses', ['channel' => __('inbox.media.channel.'.$conversation->channel->value)]));
        }
        if (! $file->exists()) {
            throw QuickReplyNotAllowed::make(__('inbox.media.gone'));
        }
        // Checked before the text goes, so a closed window never leaves the text sent without its file.
        $state = $this->window->for($conversation)->state;
        if (! $state->allowsFreeForm()) {
            throw OutsideServiceWindow::make($state);
        }

        // Starts its grace period again, so the daily prune cannot delete it under this send.
        if (InboxMediaFile::query()->whereKey($file->id)->update(['updated_at' => now()]) === 0) {
            throw QuickReplyNotAllowed::make(__('inbox.media.gone'));
        }

        $sent = [];
        $text = trim($text ?? '');
        if ($text !== '') {
            $sent[] = $this->reply->handle($conversation, $by, $text);
        }
        $locale = $conversation->customer?->preferred_language === 'en' ? 'en' : 'bn';
        $sent[] = $this->reply->handle($conversation, $by, ChatMedia::fallbackBody($type, $file->url(), $locale), [
            'attachment' => ['type' => $type, 'file_id' => $file->id],
        ]);

        return $sent;
    }
}
