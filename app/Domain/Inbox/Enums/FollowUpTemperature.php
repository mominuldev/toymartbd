<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * How interested a quiet customer looked (F8, judged by rules — no AI) from what they wrote in the visit:
 * `hot` asked about a product and about delivery, an address, a quantity or ordering; `warm` asked only
 * about a product or its price; `none` gets no reminder.
 */
enum FollowUpTemperature: string
{
    case Hot = 'hot';
    case Warm = 'warm';
    case None = 'none';
}
