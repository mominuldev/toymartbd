<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Queries;

use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Domain\Loyalty\DTOs\LoyaltyTier;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Services\SpendWindow;
use App\Support\Money;

/**
 * One customer's balances and tier (Figma B · 51 balances and "Tier" card; B · 55 summary).
 * The tier progress percentage is computed here, not in the admin (rule 1).
 */
final readonly class CustomerLoyalty
{
    public function __construct(
        public int $customerId,
        public ?LoyaltyAccount $account,
        public Money $spend12m,
        public LoyaltyTier $tier,
        public ?LoyaltyTier $nextTier,
        public ?Money $toNextTier,
        public int $progressPercent,
    ) {}

    public static function for(int $customerId, LoyaltyProgram $program): self
    {
        $spend = SpendWindow::forCustomer($customerId);
        $tier = $program->tierFor($spend);
        $next = $program->nextTierAfter($spend);
        $progress = 100;
        if ($next !== null && ! $next->threshold->isZero()) {
            $progress = (int) min(100, max(0, (int) bcdiv(bcmul($spend->toDecimal(), '100', 4), $next->threshold->toDecimal(), 0)));
        }

        return new self(
            $customerId,
            LoyaltyAccount::query()->find($customerId),
            $spend,
            $tier,
            $next,
            $next?->threshold->minus($spend),
            $progress,
        );
    }
}
