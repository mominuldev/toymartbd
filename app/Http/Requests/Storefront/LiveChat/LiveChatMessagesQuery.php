<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\LiveChat;

/** `GET /storefront/live-chat/messages?after={id}` — `after` is the `next_after` of the previous poll (0 at first). */
final class LiveChatMessagesQuery extends LiveChatRequest
{
    protected function allowedQuery(): array
    {
        return ['after'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['after' => ['sometimes', 'integer', 'min:0']];
    }

    public function cursor(): int
    {
        return max(0, $this->integer('after'));
    }
}
