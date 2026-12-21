<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\Contracts\ReplyShopFacts;
use App\Domain\Inbox\DTOs\RenderedSavedReply;
use App\Domain\Inbox\Enums\ReplyBlank;
use App\Domain\Inbox\Enums\SavedReplyMessageKind;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Support\OrderTrackingLink;
use App\Domain\Inbox\Support\ProductCard;
use App\Domain\Ordering\Models\Order;

/**
 * Fills a saved reply's blanks for one conversation, on the server (rule 1 — the admin never
 * fills a blank). Text is in the customer's language (`bn` unless they prefer English, as the
 * quick actions do). A blank with no value stays written `{key}` and is listed in `missing`:
 *
 *  - `customer_name` — the first word of the linked customer's name, else the chat's contact name;
 *  - `store_name`, `hotline`, `delivery_*`, `free_delivery_over` — {@see ReplyShopFacts}: Store settings
 *    › Business and the published courier rate card, the figures the storefront shows;
 *  - `order_number`, `order_status`, `tracking_link` — the latest order of the conversation's
 *    linked customer (the order the tracking-link quick action may share), with its tracking code.
 *    Only for a verified link ({@see Conversation::hasVerifiedCustomer()}): on live chat and the
 *    web form they stay unfilled, so an auto-answer never discloses a typed phone's orders
 *    (audit FU-X1). The tracking page asks for the phone digits (rule 22).
 *
 * A product message is available while the product is active on the online store — the rule the
 * product-card quick action enforces when it is sent. A photo, video or voice note (F1b) is available
 * while its file exists and the chat's channel takes its format ({@see ChatAttachments::forMessage()}).
 */
final class SavedReplyRenderer
{
    /** @var array<string, array<string, string|null>> the shop's blanks per locale, read once per renderer */
    private array $shop = [];

    public function __construct(private readonly ReplyShopFacts $facts, private readonly ChatAttachments $attachments) {}

    public function render(SavedReply $reply, Conversation $conversation): RenderedSavedReply
    {
        $locale = $conversation->customer?->preferred_language === 'en' ? 'en' : 'bn';
        $values = $this->values($conversation, $locale);

        $texts = [];
        $products = [];
        $missing = [];
        $files = [];
        foreach ($reply->loadMissing(['messages.product', 'messages.media', 'messages.mediaFile'])->messages as $message) {
            if ($message->kind === SavedReplyMessageKind::Product) {
                $products[] = self::product($message->product_id, $message->product, $locale);

                continue;
            }
            if ($message->kind->isMedia()) {
                $files[] = $this->attachments->forMessage($message, $conversation->channel);

                continue;
            }
            $body = (string) $message->body;
            $texts[] = (string) preg_replace_callback(ReplyBlank::PATTERN, static function (array $m) use ($values, &$missing): string {
                if (! array_key_exists($m[1], $values)) {
                    return $m[0];
                }
                $value = $values[$m[1]];
                if ($value === null) {
                    $missing[] = $m[1];

                    return $m[0];
                }

                return $value;
            }, $body);
        }

        return new RenderedSavedReply(
            text: implode("\n\n", array_filter($texts, static fn (string $t): bool => trim($t) !== '')),
            products: $products,
            missing: array_values(array_unique($missing)),
            attachments: $files,
        );
    }

    /** @return array<string, string|null> */
    private function values(Conversation $conversation, string $locale): array
    {
        // An unverified match (live chat, web form: a typed phone) is not this customer: no name
        // from their record and no order blanks — so an auto-answer naming one never sends
        // (audit FU-X1). The visitor's own name still fills `customer_name`.
        $verified = $conversation->hasVerifiedCustomer();
        $customer = $verified ? $conversation->customer : null;
        $name = trim((string) ($customer !== null ? $customer->name : $conversation->contact_name));
        $first = $name === '' ? null : (preg_split('/\s+/u', $name)[0] ?? null);

        $order = ! $verified ? null : Order::query()
            ->where('customer_id', $conversation->customer_id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->first(['id', 'number', 'status', 'tracking_code']);

        return [
            ReplyBlank::CustomerName->value => $first,
            ...($this->shop[$locale] ??= $this->facts->values($locale)),
            ReplyBlank::OrderNumber->value => $order?->number,
            ReplyBlank::OrderStatus->value => $order === null ? null : __('ai_inbox.order.'.$order->status->value, [], $locale),
            ReplyBlank::TrackingLink->value => $order === null ? null : OrderTrackingLink::forConversation($conversation, $order, $locale),
        ];
    }

    /** @return array{product_id: int, name: string, available: bool} */
    private static function product(?int $productId, ?Product $product, string $locale): array
    {
        if (! $product instanceof Product) {
            return ['product_id' => (int) $productId, 'name' => '', 'available' => false];
        }
        $name = $locale === 'bn' && is_string($product->name_bn) && $product->name_bn !== '' ? $product->name_bn : $product->name;

        return [
            'product_id' => $product->id,
            'name' => $name,
            'available' => ProductCard::shareable($product),
        ];
    }
}
