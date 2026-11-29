<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\Wishlist;

/** `GET /wishlist` and `DELETE /wishlist/{product}`: the only input is `X-Wishlist-Token`. */
final class GuestWishlistTokenRequest extends GuestWishlistRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
