<?php

declare(strict_types=1);

namespace App\Domain\Ai\Inbox\AutoReply;

use App\Domain\Inbox\Events\CustomerMessageReceived;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Services\AutoReplySettings;

/**
 * A customer wrote: when auto-reply is on for the channel, queue the AI's answer after the debounce
 * pause ({@see AutoReplyToConversation}). Every message queues a job; only the newest one answers.
 */
final readonly class ScheduleAutoReply
{
    public function __construct(private AutoReplySettings $settings) {}

    public function handle(CustomerMessageReceived $event): void
    {
        $conversation = Conversation::query()->find($event->conversationId, ['id', 'channel']);
        if ($conversation === null || ! $this->settings->enabledFor($conversation->channel)) {
            return;
        }

        AutoReplyToConversation::dispatch($event->conversationId, $event->messageId)
            ->delay(now()->addSeconds(AutoReplyToConversation::debounceSeconds()));
    }
}
