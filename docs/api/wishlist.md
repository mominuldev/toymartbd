# Guest wishlist API

## 1. Overview

Storefront spec §A22: a shopper saves toys **without signing in**. Built 2026-11-29. The signed-in list (`account/wishlist`) is unchanged.

Only the Next.js server calls these endpoints, from Server Components and Route Handlers (rule 28), with its storefront token (`storefront:read`). It keeps the guest list's token in its own httpOnly cookie and forwards it as `X-Wishlist-Token`, never in a URL. This is **not** the cart token; `docs/DATABASE-DESIGN.md` §3.3 says why.

Code: `app/Domain/Customer/Actions/` (`AddToGuestWishlist`, `RemoveFromGuestWishlist`, `MergeGuestWishlist`, `PruneGuestWishlists`) and `Http/Controllers/Api/V1/Storefront/GuestWishlistController`. Tests: `tests/Feature/Storefront/GuestWishlistTest.php`.

## 2. Endpoints (`/api/v1/storefront/…`)

| Method & path | Input | Success | Errors |
|---|---|---|---|
| `GET wishlist` | `X-Wishlist-Token` (required) | 200 `StorefrontGuestWishlist` | 404 |
| `POST wishlist` | `{product_id}`; `X-Wishlist-Token` optional | **201** when a new list was started (no header sent), otherwise **200**, including when the toy was already saved; `StorefrontGuestWishlist` | 404; 422 `product_id` (unknown or unpublished toy, or the list is full) |
| `DELETE wishlist/{product}` | `X-Wishlist-Token` (required); `{product}` is the product id | 204, also when the toy was not saved | 404 |

All three also answer 401 (no token), 403 (a token without `storefront:read`, such as a customer's), 400 `bad-request` (any query parameter except `locale`) and 429. Like the plain cart routes, they use the storefront group's rate limit and have no tighter one.

**`StorefrontGuestWishlist`** is not wrapped in `data`:

```json
{
  "token": "40 letters and digits",
  "expires_at": "2027-01-28T10:00:00+00:00",
  "item_count": 1,
  "items": [{ "product_id": 12, "saved_at": "…", "available": true, "product": { } }]
}
```

- `items` is newest first. Each is the same `StorefrontWishlistItem` as the account list, with price and stock read live. An unpublished or archived toy has `available: false` and `product: null`, so offer only "remove".
- A missing, malformed, unknown, expired or already merged token gives the same **404 `not-found`** on `GET` and `DELETE`. `POST` does too, except that **no header** starts a new list. A bad token never silently starts one.
- A list holds at most 200 toys, like the account list (`WishlistItem::MAX_ITEMS`).
- `expires_at` moves to 60 days from now on every successful `POST` or `DELETE`. `GET` does not extend it.

## 3. Merge at sign-in

Send `X-Wishlist-Token` next to `X-Cart-Token` on `POST auth/otp/verify`, `auth/password`, `auth/register/verify` and `auth/password/reset`. The session response gains:

```json
"wishlist": { "merged": 2, "item_count": 5 }
```

- `wishlist` is `null` when the header was not sent. `merged` is the number of toys added to the account, and `item_count` is the size of the account list afterwards.
- Toys already on the account stay as they are. New ones keep their `saved_at`. The newest guest saves go first until the account list holds 200; the rest are dropped.
- The guest list is deleted, so its token stops working and a repeated sign-in adds nothing. An unknown or expired token gives `merged: 0`; it never fails the sign-in.

## 4. Cleanup

`toymart:wishlists:prune` runs hourly and deletes expired lists and their items, at most 5,000 lists per run. There is no grace period, because an expired token already finds nothing.

## 5. Storefront rules

- After each successful `POST`, store `token` in an httpOnly cookie that lasts until `expires_at`. `DELETE` has no body, so refresh the cookie for another 60 days after a 204.
- A 201 is the first save on a new list: show the "Saved — add your number to keep it" toast.
- On a 404, delete the cookie. For a save, retry `POST` once without the header.
- After a successful sign-in with a non-null `wishlist`, delete the cookie and use `account/wishlist` from then on.
- These responses belong to one visitor. Never cache them, and never put the token in the page or in browser storage.
