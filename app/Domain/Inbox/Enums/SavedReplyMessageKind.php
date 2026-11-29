<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * One message of a saved reply: `text` (may name {@see ReplyBlank}s), `product` (a product card —
 * name and storefront link, sent through the quick-action product card, so no price: rule 1), or a
 * file (F1b): `image` (a media-library image), `video` or `audio` (an {@see \App\Domain\Inbox\Models\InboxMediaFile};
 * a voice note is an `audio` message).
 */
enum SavedReplyMessageKind: string
{
    case Text = 'text';
    case Product = 'product';
    case Image = 'image';
    case Video = 'video';
    case Audio = 'audio';

    /** A photo, video or voice note. */
    public function isMedia(): bool
    {
        return $this === self::Image || $this === self::Video || $this === self::Audio;
    }

    /** Video and audio live in `inbox_media_files`; an image in the media library. */
    public function usesMediaFile(): bool
    {
        return $this === self::Video || $this === self::Audio;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $k): string => $k->value, self::cases());
    }
}
