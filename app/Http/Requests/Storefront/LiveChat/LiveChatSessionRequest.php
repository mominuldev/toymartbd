<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\LiveChat;

/** A live-chat call with no body: `POST /storefront/live-chat/leave`. */
final class LiveChatSessionRequest extends LiveChatRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
