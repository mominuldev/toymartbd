<?php

declare(strict_types=1);

namespace App\Domain\Notification\Enums;

/**
 * Who a retargeting campaign is for (Figma B · 52 audience cards, B · 53 step 1).
 *
 * Four are built on data that exists: the RFM segments `lapsed` and `at_risk` (with a VIP
 * lifetime value — "VIP at risk"), abandoned carts and children's birthdays. Two are shown
 * as "not available yet" and refused by the API:
 *  - `back_in_stock` needs a notify-me list (none exists);
 *  - `viewed_not_bought` needs product views linked to a customer (`view_item` events are
 *    anonymous sessions today).
 */
enum RetargetingAudience: string
{
    case Lapsed = 'lapsed';
    case VipAtRisk = 'vip_at_risk';
    case AbandonedCart = 'abandoned_cart';
    case Birthday = 'birthday';
    case BackInStock = 'back_in_stock';
    case ViewedNotBought = 'viewed_not_bought';

    public function available(): bool
    {
        return ! in_array($this, [self::BackInStock, self::ViewedNotBought], true);
    }

    /** A segment audience can also go out once, on a date; carts and birthdays are events. */
    public function allowsOnce(): bool
    {
        return in_array($this, [self::Lapsed, self::VipAtRisk], true);
    }

    /**
     * What the trigger delay counts: days since the last order (segments), hours since the
     * cart was left, days before the child's birthday.
     *
     * @return array{unit: 'days'|'hours', min: int, max: int, default: int}
     */
    public function delay(): array
    {
        return match ($this) {
            self::AbandonedCart => ['unit' => 'hours', 'min' => 1, 'max' => 48, 'default' => 2],
            self::Birthday => ['unit' => 'days', 'min' => 1, 'max' => 30, 'default' => 14],
            default => ['unit' => 'days', 'min' => 30, 'max' => 730, 'default' => 90],
        };
    }

    /** @return list<string> */
    public static function availableValues(): array
    {
        return array_values(array_map(static fn (self $a): string => $a->value, array_filter(self::cases(), static fn (self $a): bool => $a->available())));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $a): string => $a->value, self::cases());
    }
}
