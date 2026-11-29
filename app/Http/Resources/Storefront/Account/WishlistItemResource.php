<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront\Account;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ProductListing;
use App\Domain\Customer\Models\GuestWishlistItem;
use App\Domain\Customer\Models\WishlistItem;
use App\Http\Resources\ApiResource;
use App\Http\Resources\Storefront\StorefrontProductCardResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * One saved toy with its LIVE card — price, was-price and stock read now, never copied
 * at save time. `available` is false once the product is archived or unpublished; the
 * card is then null and the storefront offers only "remove". The controller sets the
 * `product` relation to the published product (with ProductListing::RELATIONS) or null —
 * {@see self::withLiveProducts()}. The same shape serves the account list and the guest list.
 *
 * @property WishlistItem|GuestWishlistItem $resource
 */
#[SchemaName('StorefrontWishlistItem')]
final class WishlistItemResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $item = $this->resource;
        /** @var Product|null $product */
        $product = $item->getRelationValue('product');
        $live = $product !== null;

        return [
            'product_id' => (int) $item->product_id,
            /** @var string|null */
            'saved_at' => $item->created_at?->format('Y-m-d\TH:i:sP'),
            'available' => $live,
            /** @var StorefrontProductCardResource|null */
            'product' => $live ? new StorefrontProductCardResource($product) : null,
        ];
    }

    /**
     * Attach each saved toy's LIVE published product (null once archived or unpublished), with
     * one stock query for the whole list rather than one per card (Phase 9 P-10).
     *
     * @template TItem of WishlistItem|GuestWishlistItem
     *
     * @param  Collection<int, TItem>  $items
     * @return Collection<int, TItem>
     */
    public static function withLiveProducts(Collection $items): Collection
    {
        $products = Product::query()->published()->with(ProductListing::RELATIONS)
            ->whereKey($items->pluck('product_id')->unique()->values()->all())
            ->get()->keyBy('id');
        StorefrontProductCardResource::primeStock($products);

        return $items->each(static fn (WishlistItem|GuestWishlistItem $item) => $item->setRelation('product', $products->get($item->product_id)));
    }
}
