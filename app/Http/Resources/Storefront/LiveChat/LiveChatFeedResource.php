<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront\LiveChat;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A poll's answer: new lines (oldest first, at most 50), the cursor for the next poll, and the
 * live state. `next_after` never passes a shop reply still being sent, so a line may come twice —
 * de-duplicate by `id`. `shop_typing`: show "typing…". `online`: inside office hours.
 *
 * @property array{messages: list<array<string, mixed>>, next_after: int, shop_typing: bool, online: bool} $resource
 */
#[SchemaName('LiveChatFeed')]
final class LiveChatFeedResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var list<LiveChatMessageResource> */
            'data' => LiveChatMessageResource::collection($r['messages'])->resolve($request),
            /** @var int */
            'next_after' => $r['next_after'],
            /** @var bool */
            'shop_typing' => $r['shop_typing'],
            /** @var bool */
            'online' => $r['online'],
        ];
    }
}
