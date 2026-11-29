<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\CommentOperation;
use App\Domain\Inbox\Jobs\RunCommentOperation;
use App\Domain\Inbox\Models\InboxComment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * "Hide", "Unhide" and "Delete" on a comment (F6, inbox.reply). The teammate is recorded as having looked
 * at it; the Graph call goes after commit ({@see RunCommentOperation}, rule 4) and the status follows
 * Facebook's answer. A comment already removed cannot be moderated (422).
 */
final readonly class ModerateComment
{
    public function handle(InboxComment $comment, CommentOperation $operation, ?int $userId): InboxComment
    {
        if (! in_array($operation, [CommentOperation::Hide, CommentOperation::Unhide, CommentOperation::Delete], true)) {
            throw new InvalidArgumentException('Only hide, unhide or delete.');
        }

        return DB::transaction(function () use ($comment, $operation, $userId): InboxComment {
            /** @var InboxComment $c */
            $c = InboxComment::query()->lockForUpdate()->findOrFail($comment->id);
            if ($c->removed_at !== null) {
                throw ValidationException::withMessages(['comment' => __('inbox_comments.removed')]);
            }
            $c->checked_by = $userId;
            $c->checked_at = now();
            $c->save();

            RunCommentOperation::dispatch($c->id, $operation);

            return $c;
        });
    }
}
