<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Support\StorefrontUrl;

/**
 * A product card in a chat: the product's name in the customer's language and its storefront link.
 * No price — what a customer pays depends on variant and promotions, which the storefront resolves
 * (rule 1). Sent by the quick action and by saved replies; only an active product on the online store.
 */
final class ProductCard
{
    public static function shareable(?Product $product): bool
    {
        return $product instanceof Product && $product->status === ProductStatus::Active && (bool) $product->channel_online_store;
    }

    public static function text(Product $product, string $locale): string
    {
        $base = rtrim((string) config('inbox.storefront_url'), '/');
        $name = $locale === 'bn' && is_string($product->name_bn) && $product->name_bn !== '' ? $product->name_bn : $product->name;

        $text = __('inbox.quick.product_card', [
            'name' => $name,
            'url' => StorefrontUrl::url($base, $locale, '/products/'.$product->slug),
        ], $locale);

        return is_string($text) ? $text : $name;
    }
}
