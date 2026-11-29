<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront\Wishlist;

use App\Domain\Customer\Models\GuestWishlist;
use App\Domain\Customer\Models\GuestWishlistItem;
use App\Http\Resources\ApiResource;
use App\Http\Resources\Storefront\Account\WishlistItemResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * A signed-out shopper's wishlist, newest first, each toy with its LIVE card (the same
 * `StorefrontWishlistItem` shape as the account list). The token goes to the Next.js server
 * only, which keeps it in an httpOnly cookie (rule 28).
 *
 * @property GuestWishlist $resource
 */
#[SchemaName('StorefrontGuestWishlist')]
final class GuestWishlistResource extends ApiResource
{
    /** @param  Collection<int, GuestWishlistItem>  $items  with live products attached */
    public function __construct(GuestWishlist $list, private readonly string $token, private readonly Collection $items)
    {
        parent::__construct($list);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /** Opaque list token: keep it in an httpOnly cookie and send it back as `X-Wishlist-Token`. */
            'token' => $this->token,
            /**
             * The token stops working after this (60 days after the last save or remove).
             *
             * @var string
             */
            'expires_at' => $this->resource->expires_at->format('Y-m-d\TH:i:sP'),
            'item_count' => $this->items->count(),
            /** @var list<WishlistItemResource> */
            'items' => WishlistItemResource::collection($this->items),
        ];
    }
}
