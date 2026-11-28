<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Enums;

/** What a `loyalty_transactions` row records (Figma B · 51 entry chips). */
enum LoyaltyEntryType: string
{
    /** Points for a delivered order (rule 10: revenue, and so points, on delivery only). */
    case Earned = 'earned';
    /** A program bonus — the first-order bonus, credited with the first delivered order. */
    case Bonus = 'bonus';
    /** Staff added or deducted points, with a reason from {@see AdjustmentReason}. */
    case Adjusted = 'adjusted';
    /** Points taken back because the order was refunded or returned. */
    case Reversed = 'reversed';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $t): string => $t->value, self::cases());
    }
}
