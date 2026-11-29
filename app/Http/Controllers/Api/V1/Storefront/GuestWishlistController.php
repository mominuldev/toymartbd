<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Domain\Customer\Actions\AddToGuestWishlist;
use App\Domain\Customer\Actions\RemoveFromGuestWishlist;
use App\Domain\Customer\Exceptions\GuestWishlistNotFound;
use App\Domain\Customer\Models\GuestWishlist;
use App\Domain\Customer\Models\GuestWishlistItem;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Storefront\Wishlist\GuestWishlistTokenRequest;
use App\Http\Requests\Storefront\Wishlist\SaveGuestWishlistRequest;
use App\Http\Resources\Storefront\Account\WishlistItemResource;
use App\Http\Resources\Storefront\Wishlist\GuestWishlistResource;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The guest wishlist (storefront spec §A22, docs/api/wishlist.md): saving works without signing
 * in. Called only by the Next.js server with its storefront token; the list is found by its own
 * opaque token, forwarded as `X-Wishlist-Token`. Signing in merges it into the account list.
 */
final class GuestWishlistController extends ApiController
{
    /** `GET /wishlist` — the guest list, newest first, with live cards. */
    #[HeaderParameter('X-Wishlist-Token', 'The guest wishlist token.', type: 'string', required: true)]
    #[OpenApiResponse(400, 'An unlisted query parameter (`bad-request`)')]
    #[OpenApiResponse(403, 'The token lacks the `storefront:read` ability')]
    #[OpenApiResponse(404, 'No live guest wishlist has this token (`not-found`) — drop the cookie')]
    public function show(GuestWishlistTokenRequest $request): GuestWishlistResource
    {
        $token = $request->requiredWishlistToken();
        $list = GuestWishlist::forToken($token)->first() ?? throw new GuestWishlistNotFound;

        return self::resource($list, $token);
    }

    /**
     * `POST /wishlist` — save a toy; saving it again is a no-op. Without `X-Wishlist-Token` a new
     * list is started and the response is 201 with its token (show the first-save toast then).
     */
    #[HeaderParameter('X-Wishlist-Token', 'The guest wishlist token; omit to start a new list.', type: 'string')]
    #[OpenApiResponse(400, 'An unlisted query parameter (`bad-request`)')]
    #[OpenApiResponse(403, 'The token lacks the `storefront:read` ability')]
    #[OpenApiResponse(404, 'No live guest wishlist has this token (`not-found`)')]
    #[OpenApiResponse(422, 'Unknown or unpublished product, or the list is full (`validation-error`)')]
    public function store(SaveGuestWishlistRequest $request, AddToGuestWishlist $add): JsonResponse
    {
        $list = $add->handle($request->wishlistToken(), $request->productId());

        return self::resource($list, $list->plainToken ?? $request->requiredWishlistToken())
            ->response()->setStatusCode($list->wasRecentlyCreated ? 201 : 200);
    }

    /** `DELETE /wishlist/{product}` — unsave; a no-op when it was not saved. */
    #[HeaderParameter('X-Wishlist-Token', 'The guest wishlist token.', type: 'string', required: true)]
    #[OpenApiResponse(400, 'An unlisted query parameter (`bad-request`)')]
    #[OpenApiResponse(403, 'The token lacks the `storefront:read` ability')]
    #[OpenApiResponse(404, 'No live guest wishlist has this token (`not-found`)')]
    public function destroy(GuestWishlistTokenRequest $request, int $product, RemoveFromGuestWishlist $remove): Response
    {
        $remove->handle($request->requiredWishlistToken(), $product);

        return response()->noContent();
    }

    private static function resource(GuestWishlist $list, string $token): GuestWishlistResource
    {
        $items = GuestWishlistItem::query()->where('guest_wishlist_id', $list->id)->orderByDesc('id')->get();

        return new GuestWishlistResource($list, $token, WishlistItemResource::withLiveProducts($items));
    }
}
