<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\Exceptions\QuickReplyNotAllowed;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Support\OrderTrackingLink;
use App\Domain\Inbox\Support\ProductCard;
use App\Domain\Ordering\Models\Order;
use App\Models\User;

/**
 * The quick actions panel (Figma B · 22): the server composes the text, in the customer's
 * language (`bn` when unknown), and sends it as an ordinary reply through {@see SendReply}
 * — same window rule, same queue.
 *
 *  - `product_card`: the product's name and its storefront link. No price: the price a
 *    customer pays depends on variant and promotions, which the storefront resolves; a
 *    quoted price here could be wrong (rule 1). Messenger and WhatsApp unfurl the link; the
 *    live-chat widget shows a card with a "View" link (`meta.card`, no add-to-cart).
 *  - `tracking_link`: the order number and the full tracking page link with that number
 *    pre-filled ({@see OrderTrackingLink}), plus the order's tracking code on WhatsApp, Messenger and
 *    Instagram (never live chat, whose customer match is unverified). Only an order of the
 *    conversation's linked customer. Tracking still asks for the phone digits (rule 22).
 */
final readonly class SendQuickReply
{
    public const array KINDS = ['product_card', 'tracking_link'];

    public function __construct(private SendReply $reply) {}

    public function handle(Conversation $conversation, User $by, string $kind, int $targetId): ConversationMessage
    {
        $locale = $conversation->customer?->preferred_language === 'en' ? 'en' : 'bn';

        $body = match ($kind) {
            'product_card' => $this->productCard($targetId, $locale),
            'tracking_link' => $this->trackingLink($conversation, $targetId, $locale),
            default => throw QuickReplyNotAllowed::make('Unknown quick action.'),
        };

        $message = $this->reply->handle($conversation, $by, $body);
        if ($kind === 'product_card') {
            // Live chat shows it as a card (name + "View" link, built at read time); other channels
            // read the text. Only the id is kept: the name and link always come from the product now.
            $message->meta = [...($message->meta ?? []), 'card' => ['type' => 'product', 'product_id' => $targetId]];
            $message->save();
        }

        return $message;
    }

    private function productCard(int $productId, string $locale): string
    {
        $product = Product::query()->find($productId);
        if (! $product instanceof Product || ! ProductCard::shareable($product)) {
            throw QuickReplyNotAllowed::make(__('inbox.errors.product_not_shareable'));
        }

        return ProductCard::text($product, $locale);
    }

    private function trackingLink(Conversation $conversation, int $orderId, string $locale): string
    {
        $order = $conversation->customer_id === null ? null : Order::query()->where('customer_id', $conversation->customer_id)->find($orderId);
        if (! $order instanceof Order) {
            throw QuickReplyNotAllowed::make(__('inbox.errors.order_not_shareable'));
        }

        return __('inbox.quick.tracking_link', [
            'number' => $order->number,
            'url' => OrderTrackingLink::forConversation($conversation, $order, $locale),
        ], $locale);
    }
}
