<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\Models\InboxMediaFile;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A voice note or video for saved replies (F1b), or a one-off composer file (F1c: also `image`, a JPEG). `url` is public (Meta and WhatsApp fetch it). `channels`
 * says where its format can be sent; a recording kept as WebM, for one, cannot go to WhatsApp or Instagram.
 *
 * @property InboxMediaFile $resource
 */
#[SchemaName('InboxMediaFile')]
final class InboxMediaFileResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $f = $this->resource;

        return [
            'id' => $f->id,
            /** @var 'audio'|'video'|'image' */
            'kind' => $f->kind->value,
            'url' => $f->url(),
            'mime' => $f->mime,
            'filename' => $f->filename,
            'size_bytes' => $f->size_bytes,
            /** @var int|null */
            'duration_ms' => $f->duration_ms,
            'recorded' => $f->recorded,
            /** @var array{whatsapp: bool, messenger: bool, instagram: bool, live_chat: bool} Channels that take this format. */
            'channels' => SavedReplyResource::channels($f->kind->value, $f->mime),
        ];
    }
}
