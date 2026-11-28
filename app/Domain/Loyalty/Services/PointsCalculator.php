<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Services;

use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Domain\Loyalty\DTOs\LoyaltyTier;
use App\Domain\Loyalty\Enums\RoundingMode;
use App\Support\Money;

/**
 * Points for a goods value (rule 1: only the server computes them). Pure decimal arithmetic:
 *
 *     points = round(basis × points_per_100 ÷ 100 × tier multiplier)
 *
 * rounded by the program's {@see RoundingMode}. ৳1,950 at 1 point per ৳100 and 1× is 19.5 →
 * 19 rounding down, 20 to the nearest. A zero or negative basis earns nothing.
 */
final class PointsCalculator
{
    private const int SCALE = 6;

    public static function points(Money $basis, LoyaltyProgram $program, LoyaltyTier $tier): int
    {
        if ($basis->compareTo(Money::zero()) <= 0 || $program->pointsPer100 <= 0) {
            return 0;
        }

        $raw = bcdiv(bcmul(bcmul($basis->toDecimal(), (string) $program->pointsPer100, self::SCALE), $tier->multiplier, self::SCALE), '100', self::SCALE);

        return match ($program->rounding) {
            RoundingMode::Down => (int) bcadd($raw, '0', 0),
            RoundingMode::Nearest => (int) bcadd($raw, '0.5', 0),
        };
    }

    /**
     * The share of an order's earned points a partial refund takes back:
     * floor(earned × refund ÷ basis), never more than what is left to reverse.
     */
    public static function share(int $earned, Money $part, Money $basis, int $remaining): int
    {
        if ($earned <= 0 || $remaining <= 0 || $basis->compareTo(Money::zero()) <= 0) {
            return 0;
        }
        if ($part->compareTo($basis) >= 0) {
            return $remaining;
        }

        $share = (int) bcadd(bcdiv(bcmul((string) $earned, $part->toDecimal(), self::SCALE), $basis->toDecimal(), self::SCALE), '0', 0);

        return min($share, $remaining);
    }
}
