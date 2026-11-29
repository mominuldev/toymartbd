<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Enums;

/**
 * Why a parcel failed delivery and came back to the shop (return to origin), as staff record
 * it by hand — for an order shipped outside the system, or one whose courier never sent the
 * return. A fixed list so the reasons can be counted. Stored as the code on the order's
 * `order_events.meta.failed_delivery_reason`; each admin screen shows its own language's label.
 */
enum FailedDeliveryReason: string
{
    case CustomerRefused = 'customer_refused';
    case CustomerUnreachable = 'customer_unreachable';
    case WrongAddress = 'wrong_address';
    case CustomerCancelled = 'customer_cancelled';
    case Damaged = 'damaged';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $r): string => $r->value, self::cases());
    }
}
