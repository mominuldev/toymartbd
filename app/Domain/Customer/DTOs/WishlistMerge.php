<?php

declare(strict_types=1);

namespace App\Domain\Customer\DTOs;

/** What a sign-in did with the guest wishlist: toys moved across, and the account list's size after. */
final readonly class WishlistMerge
{
    public function __construct(
        public int $merged,
        public int $itemCount,
    ) {}
}
