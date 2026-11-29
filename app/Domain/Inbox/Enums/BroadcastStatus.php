<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * A broadcast's life (F9): `draft` (editable; a test may be sent) → `scheduled` (a Dhaka time) or straight
 * to `sending` (Send now, or the runner reaching the scheduled time) → `sent` once every recipient was
 * processed. `scheduled` and `sending` can be `cancelled`, which stops the remaining queue.
 */
enum BroadcastStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Sent = 'sent';
    case Cancelled = 'cancelled';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
