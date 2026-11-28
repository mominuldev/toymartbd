<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Drivers;

use App\Domain\Inbox\Contracts\InboxChannelDriver;
use App\Domain\Inbox\Contracts\ShowsTypingIndicator;
use App\Domain\Inbox\DTOs\OutboundMessage;
use App\Domain\Inbox\DTOs\SendResult;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Models\LiveChatSession;
use Illuminate\Support\Str;

/**
 * The storefront live chat (docs/api/live-chat.md). There is no provider: the visitor's widget
 * polls `GET /storefront/live-chat/messages`, which returns every `sent` shop message and marks it
 * `delivered`. So sending is only "mark it sent" — no external call, nothing logged.
 *
 * Typing ({@see ShowsTypingIndicator}, used by the AI auto-reply's typing pause) sets the session's
 * "shop typing until" a few seconds ahead; the poll reports it, and a sent message clears it.
 */
final readonly class LiveChatDriver implements InboxChannelDriver, ShowsTypingIndicator
{
    /** How long one typing call keeps "typing…" on the visitor's screen (the AI pause is ≤ 15 s). */
    public const int TYPING_SECONDS = 20;

    public function channel(): InboxChannel
    {
        return InboxChannel::LiveChat;
    }

    public function name(): string
    {
        return 'live_chat';
    }

    /** Our own transport; still never claimed as seen working in production (no widget is live yet). */
    public function isVerified(): bool
    {
        return false;
    }

    public function send(OutboundMessage $message): SendResult
    {
        LiveChatSession::query()->where('public_id', self::publicId($message->recipient))->update(['shop_typing_until' => null]);

        return SendResult::accepted('lc-'.Str::uuid()->toString());
    }

    public function typing(string $recipient, ?string $replyTo): void
    {
        LiveChatSession::query()->where('public_id', self::publicId($recipient))->update(['shop_typing_until' => now()->addSeconds(self::TYPING_SECONDS)]);
    }

    private static function publicId(string $threadId): string
    {
        return str_starts_with($threadId, LiveChatSession::THREAD_PREFIX) ? substr($threadId, strlen(LiveChatSession::THREAD_PREFIX)) : $threadId;
    }
}
