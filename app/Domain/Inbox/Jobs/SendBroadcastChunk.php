<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Jobs;

use App\Domain\Inbox\Actions\FinishBroadcast;
use App\Domain\Inbox\Actions\SendBroadcastToRecipient;
use App\Domain\Inbox\Models\InboxBroadcastRecipient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One rate-limited slice of a sending broadcast (F9): up to `inbox_broadcasts.per_second` recipients, queued
 * by {@see \App\Domain\Inbox\Actions\StartBroadcast} n seconds after the start. Only ids travel on the queue
 * — no phone, thread id or text (rule 20). Each recipient is re-checked and written by
 * {@see SendBroadcastToRecipient}; a retried chunk skips the rows already written. When the last row of the
 * broadcast is decided, the broadcast is `sent` ({@see FinishBroadcast}).
 */
final class SendBroadcastChunk implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @param  list<int>  $recipientIds */
    public function __construct(public readonly int $broadcastId, public readonly array $recipientIds)
    {
        $this->afterCommit();
        $queue = config('inbox.queue', 'notify');
        $this->onQueue(is_string($queue) ? $queue : 'notify');
    }

    public function handle(SendBroadcastToRecipient $send, FinishBroadcast $finish): void
    {
        InboxBroadcastRecipient::query()
            ->with(['broadcast', 'conversation.customer'])
            ->where('broadcast_id', $this->broadcastId)
            ->whereIn('id', $this->recipientIds)
            ->orderBy('id')
            ->get()
            ->each(static function (InboxBroadcastRecipient $recipient) use ($send): void {
                $send->handle($recipient);
            });

        $finish->handle($this->broadcastId);
    }
}
