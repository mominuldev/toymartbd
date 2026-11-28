<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Listeners;

use App\Domain\Inbox\Actions\SendWelcome;
use App\Domain\Inbox\Events\CustomerMessageReceived;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Services\WelcomeSettings;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A customer wrote: send the welcome (F3, {@see SendWelcome}) when it applies. Queued at once on the
 * inbox queue — the webhook answers fast and the typing indicator call stays off the request — so the
 * welcome lands before the debounced answer (8 s). Cheap to skip: with the welcome off for the
 * channel, it does nothing.
 */
final readonly class WelcomeCustomer implements ShouldQueue
{
    public function __construct(private SendWelcome $welcome, private WelcomeSettings $settings) {}

    public function viaQueue(): string
    {
        $queue = config('inbox.queue', 'notify');

        return is_string($queue) ? $queue : 'notify';
    }

    /** Only when the welcome is on for the channel — no job for every message of a shop without it. */
    public function shouldQueue(CustomerMessageReceived $event): bool
    {
        $conversation = Conversation::query()->find($event->conversationId, ['id', 'channel']);

        return $conversation !== null && $this->settings->enabledFor($conversation->channel);
    }

    public function handle(CustomerMessageReceived $event): void
    {
        $conversation = Conversation::query()->find($event->conversationId);
        $inbound = ConversationMessage::query()->find($event->messageId);
        if ($conversation === null || $inbound === null) {
            return;
        }

        $this->welcome->handle($conversation, $inbound);
    }
}
