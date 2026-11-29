<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Models\InboxBroadcast;
use App\Http\Requests\ApiFormRequest;

/**
 * `POST /inbox/broadcasts/{broadcast}/test` — send the broadcast to ONE chat first (F9). Needs
 * marketing.send_campaigns AND inbox.reply. The chat must be on a broadcast channel with its window open
 * (409 otherwise).
 */
final class SendInboxBroadcastTestRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $broadcast = $this->route('broadcast');

        return $broadcast instanceof InboxBroadcast && ($this->user()?->can('send', $broadcast) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** The chat that receives the test — usually the shop's own. */
            'conversation_id' => ['required', 'integer', 'exists:inbox_conversations,id'],
        ];
    }

    public function conversationId(): int
    {
        return (int) $this->integer('conversation_id');
    }
}
