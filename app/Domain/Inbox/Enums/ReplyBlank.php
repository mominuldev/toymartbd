<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * The blanks a saved reply may name, written `{key}` in a text message (Figma B · 48 "Add a
 * blank"). An allowlist: a body naming anything else is refused. Every value is filled on the
 * server when the reply is used ({@see \App\Domain\Inbox\Services\SavedReplyRenderer}) — the
 * browser never fills one, and no blank is computed money (rule 1): delivery charges are the
 * published rate card, as the storefront shows them. No product price: what a customer pays
 * depends on variant and promotions, which only the storefront resolves.
 *
 * Order blanks read the latest order of the conversation's linked customer — the same order the
 * quick-action tracking link may share — only for a verified link (never live chat or the web
 * form, matched from a typed phone; audit FU-X1). The tracking page itself still asks for the
 * phone digits (rule 22).
 */
enum ReplyBlank: string
{
    case CustomerName = 'customer_name';
    case StoreName = 'store_name';
    case Hotline = 'hotline';
    case DeliveryInsideDhaka = 'delivery_inside_dhaka';
    case DeliveryDhakaSuburb = 'delivery_dhaka_suburb';
    case DeliveryOutsideDhaka = 'delivery_outside_dhaka';
    case FreeDeliveryOver = 'free_delivery_over';
    case OrderNumber = 'order_number';
    case OrderStatus = 'order_status';
    case TrackingLink = 'tracking_link';

    /** Pattern of a blank in a body: `{` + lower-case key + `}`. */
    public const string PATTERN = '/\{([a-z_]+)\}/';

    /** @return 'customer'|'shop'|'order' */
    public function group(): string
    {
        return match ($this) {
            self::CustomerName => 'customer',
            self::OrderNumber, self::OrderStatus, self::TrackingLink => 'order',
            default => 'shop',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $b): string => $b->value, self::cases());
    }

    /**
     * Every `{key}` in a body that is not a blank.
     *
     * @return list<string>
     */
    public static function unknownIn(string $body): array
    {
        preg_match_all(self::PATTERN, $body, $m);

        return array_values(array_unique(array_diff($m[1], self::values())));
    }

    /**
     * Every blank still written as `{key}` in a text — a blank nobody filled.
     *
     * @return list<string>
     */
    public static function unfilledIn(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $m);

        return array_values(array_unique(array_intersect($m[1], self::values())));
    }
}
