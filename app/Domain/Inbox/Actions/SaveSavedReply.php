<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\SavedReplyMessageKind;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\SavedReplyMessage;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates one saved reply with its messages and its triggers (each replaced as a whole). `owner_user_id`
 * null shares it with the team. At most {@see SavedReply::MAX_REPLIES} replies — counted under a
 * lock so two saves cannot pass it. The shortcut's uniqueness is the database's unique index,
 * checked first by the FormRequest.
 */
final readonly class SaveSavedReply
{
    /**
     * @param  array{name: string, shortcut: string, folder: string|null, owner_user_id: int|null, auto_send: bool, messages: list<array{kind: SavedReplyMessageKind, body: string|null, product_id: int|null, media_id?: int|null, inbox_media_file_id?: int|null}>, triggers: list<array{kind: SavedReplyTriggerKind, raw: string, normalized: string}>, comment?: array{comment_enabled: bool, comment_public_text: string|null, comment_variants: list<string>}|null}  $values
     */
    public function handle(?SavedReply $reply, array $values, ?int $userId): SavedReply
    {
        return DB::transaction(function () use ($reply, $values, $userId): SavedReply {
            if ($reply === null) {
                if (SavedReply::query()->lockForUpdate()->count() >= SavedReply::MAX_REPLIES) {
                    throw ValidationException::withMessages(['name' => __('inbox.saved_replies.full', ['max' => SavedReply::MAX_REPLIES])]);
                }
                $reply = new SavedReply(['created_by' => $userId]);
            }

            $reply->fill([
                'name' => $values['name'],
                'shortcut' => $values['shortcut'],
                'folder' => $values['folder'],
                'owner_user_id' => $values['owner_user_id'],
                'auto_send' => $values['auto_send'],
                'updated_by' => $userId,
            ]);
            // F6: answering Facebook comments; omitted = kept. A private reply never answers comments.
            $comment = $values['comment'] ?? null;
            if ($comment !== null) {
                $reply->fill($comment);
            }
            if ($values['owner_user_id'] !== null) {
                $reply->comment_enabled = false;
            }
            $reply->save();

            SavedReplyMessage::query()->where('saved_reply_id', $reply->id)->delete();
            foreach ($values['messages'] as $position => $message) {
                SavedReplyMessage::query()->create([
                    'saved_reply_id' => $reply->id,
                    'position' => $position,
                    'kind' => $message['kind'],
                    'body' => $message['kind'] === SavedReplyMessageKind::Text ? $message['body'] : null,
                    'product_id' => $message['kind'] === SavedReplyMessageKind::Product ? $message['product_id'] : null,
                    'media_id' => $message['kind'] === SavedReplyMessageKind::Image ? ($message['media_id'] ?? null) : null,
                    'inbox_media_file_id' => $message['kind']->usesMediaFile() ? ($message['inbox_media_file_id'] ?? null) : null,
                ]);
            }

            SavedReplyTrigger::query()->where('saved_reply_id', $reply->id)->delete();
            foreach ($values['triggers'] as $trigger) {
                SavedReplyTrigger::query()->create(['saved_reply_id' => $reply->id] + $trigger);
            }

            return $reply->load(['messages.product', 'messages.media', 'messages.mediaFile', 'triggers', 'updater']);
        });
    }
}
