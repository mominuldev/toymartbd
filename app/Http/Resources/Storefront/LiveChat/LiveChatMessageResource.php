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
 * `attachment` (F1b, additive) is a photo, video or voice note from a saved reply; its `body` is the text
 * fallback with the link, so a widget that ignores `attachment` still works.
 *
 * @property array{id: int, from: string, sender_name: string|null, body: string, card: array{type: string, name: string, url: string}|null, attachment?: array{type: string, url: string, mime: string, duration_ms: int|null}|null, at: string|null} $resource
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
            /** @var array{type: 'image'|'video'|'audio', url: string, mime: string, duration_ms: int|null}|null */
            'attachment' => $m['attachment'] ?? null,
            /** @var string|null */
            'at' => $m['at'],
        ];
    }
}
