<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Jobs;

use App\Domain\Inbox\Contracts\CommentsDriver;
use App\Domain\Inbox\DTOs\CommentSendResult;
use App\Domain\Inbox\Enums\CommentOperation;
use App\Domain\Inbox\Enums\CommentStatus;
use App\Domain\Inbox\Models\InboxComment;
use App\Domain\Inbox\Services\CommentsDrivers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * One Graph call on one Facebook or Instagram comment (F6) — after commit, on the inbox queue, outside
 * any transaction (rule 4), through its post platform's {@see CommentsDriver} (rule 5, picked by
 * {@see CommentsDrivers}). The payload is the row id and the operation; the text is re-read from the row (rule 20). Idempotent: an operation already confirmed
 * (`public_reply_id`, `private_replied_at`, `is_hidden`, `removed_at`, `liked_at`) is not repeated.
 *
 *  - Not connected: nothing is sent and nothing changes — the comment stays `to_check`.
 *  - Refused: the code is kept in `last_error` and a comment nobody handled yet goes to Needs you.
 *  - A private reply only within 7 days of the comment (`private_reply_window`), one per person
 *    (`private_reply_person`), at most 750 an hour ({@see self::privateRefusal()}).
 */
final class RunCommentOperation implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const int PRIVATE_REPLY_DAYS = 7;

    /** Meta's documented private-reply rate per Page (docs/_research/meta-messaging-policy-2026.md). */
    public const int PRIVATE_REPLIES_PER_HOUR = 750;

    public int $tries;

    /** @var list<int> */
    public array $backoff;

    public function __construct(public readonly int $commentId, public readonly CommentOperation $operation)
    {
        $this->afterCommit();
        $queue = config('inbox.queue', 'notify');
        $this->onQueue(is_string($queue) ? $queue : 'notify');
        $tries = config('inbox.tries', 3);
        $this->tries = is_int($tries) ? $tries : 3;
        $backoff = config('inbox.backoff', [30, 120]);
        $this->backoff = is_array($backoff) ? array_values(array_filter($backoff, 'is_int')) : [30, 120];
    }

    public function handle(CommentsDrivers $drivers): void
    {
        $c = InboxComment::query()->with('post')->find($this->commentId);
        if ($c === null || $this->alreadyDone($c)) {
            return;
        }
        $driver = $drivers->for($c->post->platform);

        $id = $c->external_id;
        $result = match ($this->operation) {
            CommentOperation::ReplyPublic => $c->public_reply_text === null ? null : $driver->replyPublic($id, $c->public_reply_text),
            CommentOperation::ReplyPrivate => $c->private_reply_text === null ? null : ($this->privateRefusal($c) ?? $driver->replyPrivate($id, $c->private_reply_text)),
            CommentOperation::Hide => $driver->setHidden($id, true),
            CommentOperation::Unhide => $driver->setHidden($id, false),
            CommentOperation::Delete => $driver->delete($id),
            CommentOperation::Like => $driver->like($id),
        };
        if ($result === null || $result->notConnected) {
            return;
        }

        $c->refresh();
        if (! $result->ok) {
            $c->last_error = $result->code;
            if ($c->status === CommentStatus::ToCheck) {
                $c->status = CommentStatus::NeedsYou;
            }
            $c->save();

            return;
        }

        $c->last_error = null;
        match ($this->operation) {
            CommentOperation::ReplyPublic => self::replied($c, $result->id),
            CommentOperation::ReplyPrivate => self::privatelyReplied($c, $result->id),
            CommentOperation::Hide => self::hidden($c, true),
            CommentOperation::Unhide => self::hidden($c, false),
            CommentOperation::Delete => self::deleted($c),
            CommentOperation::Like => $c->liked_at = now(),
        };
        $c->save();
    }

    /**
     * Meta's private-reply rules (docs/_research/meta-messaging-policy-2026.md §3.2): within 7 days of the
     * comment; one message to the person who commented. Whether "one" is per comment or per person across
     * comments is UNVERIFIED — we refuse a second private reply to the same person within 7 days, the safe
     * reading. At most {@see self::PRIVATE_REPLIES_PER_HOUR} per Page per hour: over it the job waits.
     */
    private function privateRefusal(InboxComment $c): ?CommentSendResult
    {
        if ($c->commented_at->lt(now()->subDays(self::PRIVATE_REPLY_DAYS))) {
            return CommentSendResult::rejected('private_reply_window');
        }
        if ($c->commenter_id !== null && InboxComment::query()
            ->where('commenter_id', $c->commenter_id)->whereKeyNot($c->id)
            ->where('private_replied_at', '>=', now()->subDays(self::PRIVATE_REPLY_DAYS))->exists()) {
            return CommentSendResult::rejected('private_reply_person');
        }
        if (InboxComment::query()->where('private_replied_at', '>=', now()->subHour())->count() >= self::PRIVATE_REPLIES_PER_HOUR) {
            $this->release(600);

            return CommentSendResult::notConnected(); // nothing sent now; retried in 10 minutes
        }

        return null;
    }

    public function failed(?Throwable $e): void
    {
        $c = InboxComment::query()->find($this->commentId);
        if ($c === null) {
            return;
        }
        $c->last_error = 'unreachable';
        if ($c->status === CommentStatus::ToCheck) {
            $c->status = CommentStatus::NeedsYou;
        }
        $c->save();
    }

    private function alreadyDone(InboxComment $c): bool
    {
        if ($c->removed_at !== null) {
            return true; // Nothing can be done with a comment that is gone.
        }

        return match ($this->operation) {
            CommentOperation::ReplyPublic => $c->public_reply_id !== null,
            CommentOperation::ReplyPrivate => $c->private_replied_at !== null,
            CommentOperation::Hide => $c->is_hidden,
            CommentOperation::Unhide => ! $c->is_hidden,
            CommentOperation::Delete => false,
            CommentOperation::Like => $c->liked_at !== null,
        };
    }

    private static function replied(InboxComment $c, ?string $id): void
    {
        $c->public_reply_id = $id ?? 'sent';
        $c->public_replied_at = now();
        if (! in_array($c->status, [CommentStatus::Hidden, CommentStatus::Deleted], true)) {
            $c->status = CommentStatus::Answered;
        }
    }

    private static function privatelyReplied(InboxComment $c, ?string $id): void
    {
        $c->private_reply_id = $id;
        $c->private_replied_at = now();
    }

    private static function hidden(InboxComment $c, bool $hidden): void
    {
        $c->is_hidden = $hidden;
        if ($c->status === CommentStatus::Deleted) {
            return;
        }
        $c->status = $hidden ? CommentStatus::Hidden : ($c->public_replied_at !== null ? CommentStatus::Answered : CommentStatus::Done);
    }

    private static function deleted(InboxComment $c): void
    {
        $c->removed_at = now();
        $c->status = CommentStatus::Deleted;
    }
}
