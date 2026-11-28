<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\Contracts\ShowsTypingIndicator;
use App\Domain\Inbox\Models\Conversation;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Shows "seen · typing…" to the customer where the channel's driver can. Best effort, never throws. */
final readonly class TypingIndicator
{
    public function __construct(private InboxChannels $channels) {}

    public function show(Conversation $conversation, ?string $replyTo): void
    {
        $driver = $this->channels->sender($conversation->channel);
        if (! $driver instanceof ShowsTypingIndicator) {
            return;
        }

        try {
            $driver->typing($conversation->external_thread_id, $replyTo);
        } catch (Throwable $e) {
            Log::info('inbox.typing_failed', ['conversation_id' => $conversation->id, 'error' => $e::class]);
        }
    }
}
