<?php

declare(strict_types=1);

namespace App\Domain\Ai\Inbox\AutoReply;

use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Events\CustomerMessageReceived;
use App\Domain\Inbox\Models\Conversation;

/**
 * A customer wrote: queue the automatic answer after the debounce pause ({@see AutoReplyToConversation})
 * — the free saved-reply answer (F2), else the AI when it is on for the channel — and the F4
 * unanswered-question record. Every message queues a job; only the newest one acts.
 */
final readonly class ScheduleAutoReply
{
    public function handle(CustomerMessageReceived $event): void
    {
        $conversation = Conversation::query()->find($event->conversationId, ['id', 'channel']);
        if ($conversation === null) {
            return;
        }
        if ($conversation->channel === InboxChannel::WebForm) {
            return; // The contact form cannot be replied to.
        }
        // Always queued: besides the AI and free answers, the job records the questions nothing
        // answered (F4 learning loop) — even with the AI off and no reply answering by itself.
        // With nothing to do it stops after a few cheap checks.

        AutoReplyToConversation::dispatch($event->conversationId, $event->messageId)
            ->delay(now()->addSeconds(AutoReplyToConversation::debounceSeconds()));
    }
}
