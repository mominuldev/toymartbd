<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\DTOs\CommentChange;
use App\Domain\Inbox\Enums\CommentStatus;
use App\Domain\Inbox\Jobs\HandleInboxComment;
use App\Domain\Inbox\Models\InboxComment;
use App\Domain\Inbox\Models\InboxPost;
use Illuminate\Support\Facades\DB;

/**
 * Records one Page `feed` comment change (F6) or Instagram `comments` change (the post row keeps its
 * `platform`; an Instagram media id is the post's `external_id`), from {@see \App\Domain\Inbox\Jobs\ProcessInboxWebhook} —
 * only ever for a body whose signature was verified first (rule 19). Idempotent per comment id:
 *
 *  - `add`: the post row (once per post) and the comment row (unique `external_id`); then
 *    {@see HandleInboxComment} is queued after commit to read the post and apply the free rules. A
 *    re-delivered comment writes nothing and queues nothing.
 *  - `edited`: the new text is kept; if nothing was done with the comment yet (no rule acted, nobody
 *    looked) the rules run again on it — a phone added in an edit is still hidden.
 *  - `remove`: the comment is marked `deleted` (its author or Facebook removed it).
 *
 * A comment by the Page itself (our own replies coming back) is never stored.
 */
final readonly class IngestComment
{
    public function handle(CommentChange $change): void
    {
        if ($change->fromPage) {
            return;
        }

        DB::transaction(function () use ($change): void {
            /** @var InboxComment|null $comment */
            $comment = InboxComment::query()->where('external_id', $change->commentId)->lockForUpdate()->first();

            if ($change->verb === 'remove') {
                if ($comment !== null && $comment->removed_at === null) {
                    $comment->removed_at = now();
                    $comment->status = CommentStatus::Deleted;
                    $comment->save();
                }

                return;
            }

            if ($comment !== null) {
                if ($change->verb !== 'edited') {
                    return;
                }
                $comment->message = self::message($change->message);
                $fresh = $comment->action === null && $comment->checked_at === null && $comment->removed_at === null
                    && in_array($comment->status, [CommentStatus::ToCheck, CommentStatus::NeedsYou], true);
                if ($fresh) {
                    $comment->status = CommentStatus::ToCheck;
                }
                $comment->save();
                if ($fresh) {
                    HandleInboxComment::dispatch($comment->id);
                }

                return;
            }

            $post = $this->post($change);
            $id = InboxComment::query()->insertGetId([
                'external_id' => $change->commentId,
                'post_id' => $post->id,
                'parent_external_id' => $change->parentId,
                'commenter_id' => $change->fromId,
                'commenter_name' => $change->fromName,
                'message' => self::message($change->message),
                'commented_at' => $change->createdAt,
                'kind' => 'other',
                'status' => CommentStatus::ToCheck->value,
                'is_hidden' => false,
                'phone_hidden' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            HandleInboxComment::dispatch($id);
        });
    }

    private function post(CommentChange $change): InboxPost
    {
        InboxPost::query()->insertOrIgnore([[
            'external_id' => $change->postId,
            'platform' => $change->platform->value,
            'permalink' => $change->permalink,
            'created_at' => now(),
            'updated_at' => now(),
        ]]);
        /** @var InboxPost $post */
        $post = InboxPost::query()->where('external_id', $change->postId)->firstOrFail();
        if ($post->permalink === null && $change->permalink !== null) {
            $post->permalink = $change->permalink;
            $post->save();
        }

        return $post;
    }

    private static function message(?string $message): ?string
    {
        return $message === null ? null : mb_substr($message, 0, InboxComment::MAX_MESSAGE);
    }
}
