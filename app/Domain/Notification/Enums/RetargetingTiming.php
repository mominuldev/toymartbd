<?php

declare(strict_types=1);

namespace App\Domain\Notification\Enums;

/** When a campaign sends (B · 53 "When someone qualifies" | "Once, on a date"). */
enum RetargetingTiming: string
{
    /** Each customer once, as they qualify (the delay after the triggering event). */
    case Trigger = 'trigger';
    /** Everyone in the audience on that Dhaka date, inside the send window. */
    case Once = 'once';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $t): string => $t->value, self::cases());
    }
}
