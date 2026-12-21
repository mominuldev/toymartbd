<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Ordering\Models\Order;
use App\Support\StorefrontUrl;

/**
 * The tracking page with the order number pre-filled, for chat replies. Always the full storefront
 * URL: a chat message is not billed by length, so it never depends on the SMS short domain. The page
 * still asks for the phone digits (rule 22).
 *
 * The order's tracking code (audit S-2) rides in the link, as in every order message, but only
 * where the conversation's customer is known to be that customer: WhatsApp (the channel proves
 * the number) and Messenger/Instagram (only staff link those). Never on live chat, whose customer
 * is matched from a phone the visitor typed and nothing verified — there the customer types the
 * code from their SMS or invoice.
 */
final class OrderTrackingLink
{
    public static function url(string $orderNumber, string $locale, ?string $trackingCode = null): string
    {
        $base = config('inbox.storefront_url');
        $code = $trackingCode !== null && $trackingCode !== '' ? '&code='.rawurlencode($trackingCode) : '';

        return StorefrontUrl::url(
            is_string($base) && $base !== '' ? $base : 'https://smartjunior.com.bd',
            $locale,
            '/track?number='.rawurlencode($orderNumber).$code,
        );
    }

    /** The link for this conversation's own order: with the tracking code when the customer link is trusted. */
    public static function forConversation(Conversation $conversation, Order $order, string $locale): string
    {
        return self::url($order->number, $locale, self::carriesCode($conversation) ? $order->tracking_code : null);
    }

    public static function carriesCode(Conversation $conversation): bool
    {
        return $conversation->customer_id !== null && in_array($conversation->channel, [
            InboxChannel::WhatsApp, InboxChannel::Messenger, InboxChannel::Instagram,
        ], true);
    }
}
