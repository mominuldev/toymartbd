<?php

declare(strict_types=1);

namespace App\Domain\Customer\Exceptions;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * No live guest wishlist has this token: never issued, malformed, expired, or merged into a
 * customer's list at sign-in. A 404 `not-found` problem; the storefront drops its cookie.
 */
final class GuestWishlistNotFound extends NotFoundHttpException
{
    public function __construct()
    {
        parent::__construct('Wishlist not found.');
    }
}
