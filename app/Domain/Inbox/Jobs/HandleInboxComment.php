<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Jobs;

use App\Domain\Inbox\Actions\ApplyCommentRules;
use App\Domain\Inbox\Actions\LinkPostProduct;
use App\Domain\Inbox\Models\InboxComment;
use App\Domain\Inbox\Services\CommentsDrivers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One new Facebook or Instagram comment (F6), after the webhook's transaction committed. First the post (or Instagram media) is read
 * from Graph once, with its platform's driver — the call happens here, outside any transaction (rule 4) — and a product in its caption is
 * linked ({@see LinkPostProduct}); then the free rules decide ({@see ApplyCommentRules}). The payload is
 * only the row id: no text, name or phone on the queue (rule 20).
 */
final class HandleInboxComment implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $commentId)
    {
        $this->afterCommit();
        $queue = config('inbox.queue', 'notify');
        $this->onQueue(is_string($queue) ? $queue : 'notify');
    }

    public function handle(CommentsDrivers $drivers, LinkPostProduct $link, ApplyCommentRules $rules): void
    {
        $comment = InboxComment::query()->with('post')->find($this->commentId);
        if ($comment === null) {
            return;
        }

        if ($comment->post->fetched_at === null) {
            $data = $drivers->for($comment->post->platform)->post($comment->post->external_id);
            if ($data !== null) {
                $link->fromCaption($comment->post->id, $data);
            }
        }

        $rules->handle($comment->id);
    }
}
