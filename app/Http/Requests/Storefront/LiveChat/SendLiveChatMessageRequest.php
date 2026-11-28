<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\LiveChat;

/**
 * `POST /storefront/live-chat/messages` — one visitor message. `client_message_id` is a UUID the
 * widget makes once per message and re-sends on every retry: a retry returns the stored message
 * (200) instead of a second copy (201 the first time).
 */
final class SendLiveChatMessageRequest extends LiveChatRequest
{
    public const int MAX_BODY = 2000;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_message_id' => ['required', 'string', 'uuid'],
            'body' => ['required', 'string', 'max:'.self::MAX_BODY],
        ];
    }

    public function clientMessageId(): string
    {
        return strtolower($this->string('client_message_id')->toString());
    }

    public function body(): string
    {
        return trim($this->string('body')->toString());
    }
}
