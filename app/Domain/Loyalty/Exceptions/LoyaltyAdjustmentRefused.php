<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Exceptions;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** A staff adjustment the program cannot accept — rendered as a 422, in the caller's language. */
final class LoyaltyAdjustmentRefused extends UnprocessableEntityHttpException
{
    public static function overLimit(int $limit): self
    {
        return new self((string) __('loyalty.adjust_over_limit', ['limit' => number_format($limit)]));
    }

    public static function belowZero(int $balance): self
    {
        return new self((string) __('loyalty.adjust_below_zero', ['balance' => number_format($balance)]));
    }
}
