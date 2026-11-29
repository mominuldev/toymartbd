<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront\Account;

use App\Domain\Cart\DTOs\PricedCart;
use App\Domain\Customer\DTOs\CustomerSession;
use App\Domain\Customer\DTOs\WishlistMerge;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The answer to a correct sign-in code: the customer's bearer token — returned once, to
 * the Next.js server, which keeps it in an httpOnly cookie (rule 28) — and the cart the
 * guest cart was merged into, whose token replaces the storefront's cart cookie, and — when
 * `X-Wishlist-Token` was sent — what became of the guest wishlist (drop its cookie: the token
 * no longer resolves).
 *
 * @property CustomerSession $resource
 */
#[SchemaName('StorefrontAccountSession')]
final class AccountSessionResource extends ApiResource
{
    public function __construct(CustomerSession $session, private readonly ?PricedCart $cart, private readonly ?WishlistMerge $wishlist = null)
    {
        parent::__construct($session);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->resource;

        return [
            /** Sanctum bearer token for `/storefront/account/*`. Shown once. */
            'token' => $session->plainTextToken,
            /** @var string */
            'expires_at' => $session->expiresAt->format('Y-m-d\TH:i:sP'),
            'is_new_customer' => $session->isNewCustomer,
            'customer' => new AccountResource($session->customer),
            /** @var array{token: string, item_count: int}|null */
            'cart' => $this->cart === null ? null : ['token' => $this->cart->cart->token, 'item_count' => $this->cart->cart->item_count],
            /**
             * Null unless `X-Wishlist-Token` was sent. `merged`: toys moved onto the account list
             * (0 for an unknown or expired token); `item_count`: the account list's size after.
             *
             * @var array{merged: int, item_count: int}|null
             */
            'wishlist' => $this->wishlist === null ? null : ['merged' => $this->wishlist->merged, 'item_count' => $this->wishlist->itemCount],
        ];
    }
}
