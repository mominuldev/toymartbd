<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Enums;

/** How a fractional point is settled when points are earned (Figma B · 50 "Rounding"). */
enum RoundingMode: string
{
    /** ৳1,950 at 1 point per ৳100 earns 19 points. */
    case Down = 'down';
    /** Half or more rounds up: ৳1,950 earns 20 points. */
    case Nearest = 'nearest';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $r): string => $r->value, self::cases());
    }
}
