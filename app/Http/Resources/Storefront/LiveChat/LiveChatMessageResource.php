<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront\LiveChat;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One line of the visitor's chat (docs/api/live-chat.md). `from`: `visitor` (their own) or `shop`.
 * `sender_name` (shop only) is what the visitor sees: the team name, or "{first name} · {team}"
 * for a staff reply when the shop shows staff names. Never an AI label, a note or a system line.
 * `card` is a product the shop shared: its name and the storefront link ("View"), nothing else.
 *
 * @property array{id: int, from: string, sender_name: string|null, body: string, card: array{type: string, name: string, url: string}|null, at: string|null} $resource
 */
#[SchemaName('LiveChatMessage')]
final class LiveChatMessageResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $m = $this->resource;

        return [
            /** @var int */
            'id' => $m['id'],
            /** @var 'visitor'|'shop' */
            'from' => $m['from'],
            /** @var string|null */
            'sender_name' => $m['sender_name'],
            /** @var string */
            'body' => $m['body'],
            /** @var array{type: 'product', name: string, url: string}|null */
            'card' => $m['card'],
            /** @var string|null */
            'at' => $m['at'],
        ];
    }
}
