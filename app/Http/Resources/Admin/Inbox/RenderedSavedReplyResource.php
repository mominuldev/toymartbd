<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\DTOs\RenderedSavedReply;
use App\Domain\Inbox\Models\SavedReply;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A saved reply filled in for one conversation, for the composer's `/` picker (Figma B · 49).
 * `text` goes into the composer as it is; `missing` lists blanks the server could not fill (still
 * `{key}` in the text); a product with `available: false` is no longer on the online store.
 *
 * @property array{reply: SavedReply, rendered: RenderedSavedReply} $resource
 */
#[SchemaName('InboxRenderedSavedReply')]
final class RenderedSavedReplyResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $reply = $this->resource['reply'];
        $rendered = $this->resource['rendered'];

        return [
            /** @var int */
            'id' => $reply->id,
            /** @var string */
            'name' => $reply->name,
            /** @var string */
            'shortcut' => $reply->shortcut,
            /** @var string|null */
            'folder' => $reply->folder,
            /** @var bool */
            'shared' => $reply->isShared(),
            /** The reply's text messages, filled in, joined by a blank line: what the composer receives. */
            'text' => $rendered->text,
            /** @var list<array{id: int, name: string, available: bool}> */
            'products' => array_map(static fn (array $p): array => ['id' => $p['product_id'], 'name' => $p['name'], 'available' => $p['available']], $rendered->products),
            /** @var list<array{type: 'image'|'video'|'audio', url: string|null, name: string, duration_ms: int|null, available: bool}> Photos, videos and voice notes (F1b), sent after the text; `available: false` = gone, or this chat's channel cannot take its format. */
            'attachments' => array_map(static fn (array $a): array => ['type' => $a['type'], 'url' => $a['url'], 'name' => $a['name'], 'duration_ms' => $a['duration_ms'], 'available' => $a['available']], $rendered->attachments),
            /** @var list<string> */
            'missing' => $rendered->missing,
            /**
             * Every blank filled, every product still on the store and every file sendable here: it can go as it is.
             *
             * @var bool
             */
            'ready' => $rendered->ready(),
        ];
    }
}
