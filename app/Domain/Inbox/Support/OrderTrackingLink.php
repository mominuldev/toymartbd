<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Support\StorefrontUrl;

/**
 * The tracking page with the order number pre-filled, for chat replies. Always the full storefront
 * URL: a chat message is not billed by length, so it never depends on the SMS short domain. The page
 * still asks for the phone digits (rule 22).
 */
final class OrderTrackingLink
{
    public static function url(string $orderNumber, string $locale): string
    {
        $base = config('inbox.storefront_url');

        return StorefrontUrl::url(
            is_string($base) && $base !== '' ? $base : 'https://smartjunior.com.bd',
            $locale,
            '/track?number='.rawurlencode($orderNumber),
        );
    }
}
