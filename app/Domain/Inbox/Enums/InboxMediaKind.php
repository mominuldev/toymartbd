<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/** What an {@see \App\Domain\Inbox\Models\InboxMediaFile} holds (F1b). Images live in the media library. */
enum InboxMediaKind: string
{
    case Audio = 'audio';
    case Video = 'video';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $k): string => $k->value, self::cases());
    }
}
