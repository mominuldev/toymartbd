<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * What a Facebook comment is (F6), decided by rules — never by AI:
 *  - `question`: a saved reply's trigger matched, or it asks something (`?`);
 *  - `praise`: only blessings or praise ("Mashallah", "খুব সুন্দর", ❤️);
 *  - `complaint`: an attack on the business or a complaint (lexicon) — never answered automatically;
 *  - `junk`: a blocked word, or nothing but punctuation/greeting;
 *  - `other`: anything else.
 */
enum CommentKind: string
{
    case Question = 'question';
    case Praise = 'praise';
    case Complaint = 'complaint';
    case Junk = 'junk';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $k): string => $k->value, self::cases());
    }
}
