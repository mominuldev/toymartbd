<?php

declare(strict_types=1);

namespace App\Domain\Content\Blog\Services;

use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Which linked products a post may show (guide picks and manual related products): only
 * products that are live (active, published, not archived) AND have an active variant with
 * available stock. Anything else is hidden on read — the row stays, so the pick returns when
 * the product is restocked or republished (rule 25c's guardrails, applied to content).
 *
 * Stock comes from Catalog's listing projection (`product_listing_stats`), never the Inventory domain.
 */
final class BlogProductPicks
{
    /** Eager loads a storefront product card needs (ProductListing::RELATIONS). */
    public const array CARD_RELATIONS = ['brand', 'activeVariants', 'images'];

    /**
     * The visible products among `$productIds`, keyed by id, each marked `listing_in_stock = 1`
     * so the card resource needs no further stock query.
     *
     * @param  list<int>  $productIds
     * @return array<int, Product>
     */
    public function visible(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map(intval(...), $productIds)));
        if ($productIds === []) {
            return [];
        }

        // In stock = an active variant with available stock: the listing projection's flag (audit A-2).
        $inStock = DB::table('product_listing_stats')
            ->where('in_stock', true)
            ->whereIn('product_id', $productIds)
            ->pluck('product_id')
            ->map(intval(...))
            ->all();

        if ($inStock === []) {
            return [];
        }

        $out = [];
        foreach (Product::query()->published()->whereIn('products.id', $inStock)->with(self::CARD_RELATIONS)->get() as $product) {
            $product->setAttribute('listing_in_stock', 1);
            $out[$product->id] = $product;
        }

        return $out;
    }
}
