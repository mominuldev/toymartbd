<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\Wishlist;

/**
 * The guest wishlist token the Next.js server forwards from its httpOnly cookie as the
 * `X-Wishlist-Token` header — never in the URL, so it stays out of access logs. Used by the guest
 * wishlist endpoints and by the four sign-in endpoints, which merge the list into the account.
 */
trait ReadsWishlistToken
{
    public function wishlistToken(): ?string
    {
        $token = $this->header(GuestWishlistRequest::TOKEN_HEADER);

        return is_string($token) && $token !== '' ? $token : null;
    }
}
