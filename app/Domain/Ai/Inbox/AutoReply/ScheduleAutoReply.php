<?php

declare(strict_types=1);

namespace App\Domain\Ai\Inbox\AutoReply;

use App\Domain\Inbox\Events\CustomerMessageReceived;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\AutoReplySettings;

/**
 * A customer wrote: queue the automatic answer after the debounce pause ({@see AutoReplyToConversation})
 * when the AI auto-reply is on for the channel, or when any saved reply answers by itself (F2 — free
 * answers work with the AI off). Every message queues a job; only the newest one answers.
 */
final readonly class ScheduleAutoReply
{
    public function __construct(private AutoReplySettings $settings) {}

    public function handle(CustomerMessageReceived $event): void
    {
        $conversation = Conversation::query()->find($event->conversationId, ['id', 'channel']);
        if ($conversation === null) {
            return;
        }
        if (! $this->settings->enabledFor($conversation->channel) && ! SavedReply::query()->autoAnswering()->exists()) {
            return;
        }

        AutoReplyToConversation::dispatch($event->conversationId, $event->messageId)
            ->delay(now()->addSeconds(AutoReplyToConversation::debounceSeconds()));
    }
}
