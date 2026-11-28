<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Enums;

/** Add or deduct, chosen on the Adjust balance panel (Figma B · 51). */
enum AdjustmentDirection: string
{
    case Add = 'add';
    case Deduct = 'deduct';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $d): string => $d->value, self::cases());
    }
}
