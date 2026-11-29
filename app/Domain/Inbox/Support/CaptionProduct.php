<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;

/**
 * Which product a Page post shows, read from its caption for free (F6; no image recognition): a
 * storefront link `/products/{slug}`, a variant SKU, or a hyphenated product slug written in it. The
 * first found wins; nothing found → null, and staff set it with "Fix product".
 */
final class CaptionProduct
{
    public static function find(?string $caption): ?Product
    {
        if ($caption === null || trim($caption) === '') {
            return null;
        }

        preg_match_all('~/products/([a-z0-9][a-z0-9-]{1,190})~i', $caption, $links);
        $slugs = array_map('strtolower', $links[1]);
        if ($slugs !== []) {
            $product = Product::query()->whereIn('slug', $slugs)->orderBy('id')->first();
            if ($product instanceof Product) {
                return $product;
            }
        }

        preg_match_all('/[A-Za-z0-9][A-Za-z0-9._\-\/]{2,63}/', $caption, $m);
        $tokens = array_values(array_unique(array_map(static fn (string $t): string => rtrim($t, '.-/'), $m[0])));
        $tokens = array_values(array_filter($tokens, static fn (string $t): bool => strlen($t) >= 4));
        if ($tokens === []) {
            return null;
        }

        $skus = array_values(array_unique([...$tokens, ...array_map('strtoupper', $tokens)]));
        $variant = ProductVariant::query()->whereIn('sku', $skus)->orderBy('id')->first(['id', 'product_id']);
        if ($variant instanceof ProductVariant) {
            return Product::query()->find($variant->product_id);
        }

        $slugs = array_values(array_filter(array_map('strtolower', $tokens), static fn (string $t): bool => str_contains($t, '-')));

        return $slugs === [] ? null : Product::query()->whereIn('slug', $slugs)->orderBy('id')->first();
    }
}
