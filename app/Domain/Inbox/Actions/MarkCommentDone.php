<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\CommentStatus;
use App\Domain\Inbox\Models\InboxComment;
use Illuminate\Support\Facades\DB;

/** "Done" on a comment (F6, inbox.reply): a teammate looked at it; it leaves To check and Needs you. */
final readonly class MarkCommentDone
{
    public function handle(InboxComment $comment, ?int $userId): InboxComment
    {
        return DB::transaction(function () use ($comment, $userId): InboxComment {
            /** @var InboxComment $c */
            $c = InboxComment::query()->lockForUpdate()->findOrFail($comment->id);
            if ($c->status !== CommentStatus::Deleted && $c->status !== CommentStatus::Hidden) {
                $c->status = CommentStatus::Done;
            }
            $c->checked_by = $userId;
            $c->checked_at = now();
            $c->save();

            return $c;
        });
    }
}
