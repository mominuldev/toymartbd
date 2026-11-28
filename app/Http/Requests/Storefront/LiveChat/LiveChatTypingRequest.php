<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\LiveChat;

/** `POST /storefront/live-chat/typing` — `{typing: true}` while the visitor types (every few seconds), `false` when they stop. */
final class LiveChatTypingRequest extends LiveChatRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['typing' => ['required', 'boolean']];
    }
}
