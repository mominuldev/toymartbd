<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * One message of a saved reply: `text` (may name {@see ReplyBlank}s) or `product` (a product card —
 * name and storefront link, sent through the quick-action product card, so no price: rule 1).
 */
enum SavedReplyMessageKind: string
{
    case Text = 'text';
    case Product = 'product';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $k): string => $k->value, self::cases());
    }
}
