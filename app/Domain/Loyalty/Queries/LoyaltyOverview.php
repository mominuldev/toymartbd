<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Queries;

use App\Domain\Customer\Models\Customer;
use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Domain\Loyalty\Enums\LoyaltyEntryType;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Domain\Loyalty\Services\SpendWindow;
use App\Support\DhakaDate;
use App\Support\Money;

/**
 * Every figure on the loyalty overview (Figma B · 49), computed here so the admin only formats
 * (rule 1). Points flow is over the last 30 Dhaka days (rule 11). Earn only (owner decision
 * 2026-11-28): there is no redemption, expiry or store credit to report, so none is invented.
 */
final class LoyaltyOverview
{
    public const int FLOW_DAYS = 30;

    /** @return array<string, mixed> */
    public static function compute(LoyaltyProgram $program): array
    {
        $members = LoyaltyAccount::query()->count();
        $withDelivered = Customer::query()->where('delivered_orders_count', '>', 0)->count();

        $spends = SpendWindow::all();
        $memberIds = LoyaltyAccount::query()->pluck('customer_id')->all();
        $tierCounts = array_fill_keys(array_map(static fn ($t): string => $t->code, $program->tiers), 0);
        foreach ($memberIds as $id) {
            $tierCounts[$program->tierFor($spends[(int) $id] ?? Money::zero())->code]++;
        }

        $today = DhakaDate::today();
        $from = DhakaDate::todayDate()->subDays(self::FLOW_DAYS - 1)->format('Y-m-d');
        $flow = LoyaltyTransaction::query()->toBase()
            ->whereBetween('occurred_on', [$from, $today])
            ->groupBy('type')
            ->selectRaw('type, SUM(points) as points')
            ->pluck('points', 'type');
        $issued = (int) ($flow[LoyaltyEntryType::Earned->value] ?? 0) + (int) ($flow[LoyaltyEntryType::Bonus->value] ?? 0);
        $reversed = (int) ($flow[LoyaltyEntryType::Reversed->value] ?? 0);
        $adjusted = (int) ($flow[LoyaltyEntryType::Adjusted->value] ?? 0);

        return [
            'members' => $members,
            'customers_with_delivered' => $withDelivered,
            'members_share_percent' => self::percent($members, $withDelivered),
            'points_outstanding' => (int) LoyaltyAccount::query()->sum('points_balance'),
            'repeat_rate' => [
                'overall_percent' => self::repeatPercent(null),
                'members_percent' => self::repeatPercent(true),
                'others_percent' => self::repeatPercent(false),
            ],
            'tiers' => array_map(static fn ($tier): array => $tier->toArray() + [
                'members' => $tierCounts[$tier->code] ?? 0,
                'share_percent' => self::percent($tierCounts[$tier->code] ?? 0, $members),
            ], $program->tiers),
            'flow' => [
                'from' => $from,
                'to' => $today,
                'issued' => $issued,
                'reversed' => $reversed,
                'adjusted' => $adjusted,
                'net' => $issued + $reversed + $adjusted,
            ],
        ];
    }

    /** Share of customers with a delivered order who have at least two — everyone (null), members, or everyone else. */
    private static function repeatPercent(?bool $members): ?int
    {
        $base = Customer::query()->where('delivered_orders_count', '>', 0);
        if ($members !== null) {
            $base->{$members ? 'whereIn' : 'whereNotIn'}('id', LoyaltyAccount::query()->select('customer_id'));
        }
        $all = (clone $base)->count();

        return $all === 0 ? null : self::percent((clone $base)->where('delivered_orders_count', '>=', 2)->count(), $all);
    }

    private static function percent(int $part, int $whole): int
    {
        return $whole === 0 ? 0 : (int) round($part * 100 / $whole);
    }
}
