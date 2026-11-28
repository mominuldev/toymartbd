<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Enums;

/**
 * Why staff adjusted a balance — a fixed list, stored as its code (Figma B · 51 "Reason";
 * each screen shows its own language's label). Placeholder list until the owner confirms it.
 */
enum AdjustmentReason: string
{
    case GoodwillLateDelivery = 'goodwill_late_delivery';
    case GoodwillDamagedItem = 'goodwill_damaged_item';
    case GoodwillComplaint = 'goodwill_complaint';
    /** Points the customer should have earned but did not (e.g. a phone added after the sale). */
    case MissingPoints = 'missing_points';
    /** A staff mistake corrected. */
    case Correction = 'correction';
    /** Points removed for abuse of the program. */
    case Abuse = 'abuse';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $r): string => $r->value, self::cases());
    }
}
