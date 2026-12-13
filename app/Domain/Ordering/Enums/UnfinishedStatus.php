<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Enums;

/**
 * An unfinished order's place on the list, derived on read (never stored): converted when
 * the cart became an order after staff followed it up, dropped when the latest call said
 * not interested or wrong number, follow-up when someone has called, else not contacted.
 */
enum UnfinishedStatus: string
{
    case NotContacted = 'not_contacted';
    case FollowUp = 'follow_up';
    case Converted = 'converted';
    case Dropped = 'dropped';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
