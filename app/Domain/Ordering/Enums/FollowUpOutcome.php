<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Enums;

/**
 * What came of a staff call about an unfinished order. `not_interested` and `wrong_number`
 * drop the checkout from the open list; anything else keeps it in follow-up. Turning it
 * into an order is not an outcome — it is the order itself (`source_cart_id`).
 */
enum FollowUpOutcome: string
{
    case NoAnswer = 'no_answer';
    case SwitchedOff = 'switched_off';
    case CallBack = 'call_back';
    case WillOrder = 'will_order';
    case NotInterested = 'not_interested';
    case WrongNumber = 'wrong_number';

    public function drops(): bool
    {
        return $this === self::NotInterested || $this === self::WrongNumber;
    }

    /** @return list<string> */
    public static function dropping(): array
    {
        return [self::NotInterested->value, self::WrongNumber->value];
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
