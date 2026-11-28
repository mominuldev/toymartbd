<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Loyalty;

use App\Domain\Loyalty\Queries\CustomerLoyalty;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One customer's loyalty (Figma B · 51 balances and Tier card, B · 55 summary). `member` is
 * false until the customer's first ledger row. `progress_percent` (0–100) is the 12-month spend
 * against the next tier's threshold, computed by the server.
 *
 * @property array{loyalty: CustomerLoyalty, enabled: bool, adjust_limit_points: int, can_exceed_limit: bool} $resource
 */
#[SchemaName('CustomerLoyalty')]
final class CustomerLoyaltyResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $l = $this->resource['loyalty'];
        $account = $l->account;

        return [
            /** @var int */
            'customer_id' => $l->customerId,
            'member' => $l->account !== null,
            /**
             * The program is switched on.
             *
             * @var bool
             */
            'enabled' => $this->resource['enabled'],
            /** @var int */
            'points_balance' => $account === null ? 0 : $account->points_balance,
            /** @var int */
            'points_earned' => $account === null ? 0 : $account->points_earned,
            /** @var int */
            'points_reversed' => $account === null ? 0 : $account->points_reversed,
            /** @var int */
            'points_adjusted' => $account === null ? 0 : $account->points_adjusted,
            /** Delivered goods value in the last 12 months (Dhaka dates). */
            'spend_12m' => $l->spend12m->toDecimal(),
            'tier' => new LoyaltyTierResource($l->tier),
            'next_tier' => $l->nextTier === null ? null : new LoyaltyTierResource($l->nextTier),
            /** Spend still needed for the next tier; null at the top. */
            'to_next_tier' => $l->toNextTier?->toDecimal(),
            /** @var int */
            'progress_percent' => $l->progressPercent,
            'last_activity_at' => $account?->last_activity_at?->toIso8601String(),
            /**
             * The most points one adjustment may move without the owner.
             *
             * @var int
             */
            'adjust_limit_points' => $this->resource['adjust_limit_points'],
            /**
             * The signed-in user may adjust above the limit (the owner).
             *
             * @var bool
             */
            'can_exceed_limit' => $this->resource['can_exceed_limit'],
        ];
    }
}
