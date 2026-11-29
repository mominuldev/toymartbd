<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\Models\Conversation;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A chat a broadcast test may go to (F9): on a broadcast channel with its 24-hour window open. Name and
 * channel only — no phone (rule 20).
 *
 * @property Conversation $resource
 */
#[SchemaName('InboxBroadcastTestChat')]
final class InboxBroadcastTestChatResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $c = $this->resource;

        return [
            'id' => $c->id,
            /** @var string|null */
            'contact_name' => $c->contact_name,
            /** @var string */
            'channel' => $c->channel->value,
            /** @var string|null */
            'last_inbound_at' => $c->last_inbound_at?->toIso8601String(),
            /** @var string|null When Meta's window closes. */
            'window_closes_at' => $c->windowExpiresAt()?->toIso8601String(),
        ];
    }
}
