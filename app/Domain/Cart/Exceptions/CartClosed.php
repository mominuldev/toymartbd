<?php

declare(strict_types=1);

namespace App\Domain\Cart\Exceptions;

use RuntimeException;

/** The cart already became an order (or was merged or purged) — staff cannot act on it any more. */
final class CartClosed extends RuntimeException
{
    public function __construct(public readonly int $cartId)
    {
        parent::__construct('This checkout is already closed: it became an order or no longer exists.');
    }
}
