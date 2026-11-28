<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Loyalty;

use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Services\LoyaltySettings;
use App\Http\Resources\ApiResource;
use App\Support\Money;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One loyalty member (Figma B · 49 "Top members", the Members tab). The phone is always masked
 * (rule 20). `tier` is the tier the 12-month delivered spend reaches today.
 *
 * @property LoyaltyAccount $resource
 */
#[SchemaName('LoyaltyMember')]
final class LoyaltyMemberResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $account = $this->resource;
        $raw = $account->getAttribute('spend_12m');
        $spend = Money::of(is_numeric($raw) ? bcadd((string) $raw, '0', 2) : '0');
        $lastOrder = $account->customer->last_order_at;

        return [
            'customer_id' => $account->customer_id,
            'name' => $account->customer->name,
            /** e.g. `01711•••482` */
            'phone_masked' => $account->customer->maskedPhone(),
            /** Tier code, e.g. `gold`. */
            'tier' => app(LoyaltySettings::class)->program()->tierFor($spend)->code,
            'points_balance' => $account->points_balance,
            /** Delivered goods value in the last 12 months (Dhaka dates), e.g. `48600.00`. */
            'spend_12m' => $spend->toDecimal(),
            'last_order_at' => $lastOrder?->toIso8601String(),
            'last_activity_at' => $account->last_activity_at?->toIso8601String(),
        ];
    }
}
