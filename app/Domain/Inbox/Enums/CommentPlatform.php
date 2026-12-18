<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * Where a post and its comments live (F6 Facebook Page comments; Instagram comments 2026-12-18). Both ride
 * the one Facebook Login connection: Instagram through the Page-linked professional account
 * (`instagram_manage_comments`), never Instagram Login.
 */
enum CommentPlatform: string
{
    case Facebook = 'facebook';
    case Instagram = 'instagram';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $p): string => $p->value, self::cases());
    }
}
