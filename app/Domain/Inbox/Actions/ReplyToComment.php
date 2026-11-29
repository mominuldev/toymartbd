<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\CommentOperation;
use App\Domain\Inbox\Jobs\RunCommentOperation;
use App\Domain\Inbox\Models\InboxComment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Reply publicly" (F6, inbox.reply): a teammate's own line under the comment. Stored on the row and sent
 * by {@see RunCommentOperation} after commit (rule 4); the comment becomes `answered` once Facebook
 * confirms. A removed comment cannot be answered (422).
 */
final readonly class ReplyToComment
{
    public function handle(InboxComment $comment, string $text, ?int $userId): InboxComment
    {
        return DB::transaction(function () use ($comment, $text, $userId): InboxComment {
            /** @var InboxComment $c */
            $c = InboxComment::query()->lockForUpdate()->findOrFail($comment->id);
            if ($c->removed_at !== null) {
                throw ValidationException::withMessages(['text' => __('inbox_comments.removed')]);
            }
            $c->public_reply_text = $text;
            $c->public_reply_by = $userId;
            $c->public_reply_id = null;
            $c->public_replied_at = null;
            $c->checked_by = $userId;
            $c->checked_at = now();
            $c->save();

            RunCommentOperation::dispatch($c->id, CommentOperation::ReplyPublic);

            return $c;
        });
    }
}
