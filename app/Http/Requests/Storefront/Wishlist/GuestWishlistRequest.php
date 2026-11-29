<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\Wishlist;

use App\Http\Requests\ApiFormRequest;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Base for the guest wishlist endpoints (storefront spec §A22, docs/api/wishlist.md). The list is
 * found by its own opaque token in `X-Wishlist-Token`; the route's `storefront:read` ability
 * authorises the request. Query parameters are an allowlist (rule 16): only `locale`
 * (ResolveLocale's); anything else is a 400 `bad-request`.
 */
abstract class GuestWishlistRequest extends ApiFormRequest
{
    use ReadsWishlistToken;

    public const string TOKEN_HEADER = 'X-Wishlist-Token';

    /** Query parameters these endpoints accept. */
    public const array PARAMETERS = ['locale'];

    public function authorize(): bool
    {
        return true;
    }

    /** @throws BadRequestHttpException */
    protected function prepareForValidation(): void
    {
        $unknown = array_diff(array_map(strval(...), array_keys($this->query())), self::PARAMETERS);

        if ($unknown !== []) {
            throw new BadRequestHttpException('Unknown query parameter(s): '.implode(', ', $unknown).'. Allowed: locale.');
        }
    }

    /** The token, or '' — which matches no list, so the answer is the same 404 as an unknown token. */
    public function requiredWishlistToken(): string
    {
        return $this->wishlistToken() ?? '';
    }
}
