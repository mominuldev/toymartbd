<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Services;

use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Support\DhakaDate;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Delivered spend in the 12 months that decide a tier (Figma B · 49 "Tiers · delivered spend in
 * the last 12 months"), read from the ledger's `basis_amount` — earned rows add the goods value,
 * reversals take it back — over Dhaka dates (rule 11). A window ending on `$until` covers
 * the 12 months up to and including that day.
 */
final class SpendWindow
{
    public const int MONTHS = 12;

    /** The first Dhaka day of the window that ends on `$until` (Y-m-d). */
    public static function from(string $until): string
    {
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $until, DhakaDate::zone()) ?? DhakaDate::todayDate();

        return $end->subMonthsNoOverflow(self::MONTHS)->addDay()->format('Y-m-d');
    }

    /** One customer's spend in the window ending today, or on `$until`; `$exceptOrderId` is left out. */
    public static function forCustomer(int $customerId, ?string $until = null, ?int $exceptOrderId = null): Money
    {
        $until ??= DhakaDate::today();
        $sum = LoyaltyTransaction::query()
            ->where('customer_id', $customerId)
            ->whereBetween('occurred_on', [self::from($until), $until])
            ->when($exceptOrderId !== null, static fn ($q) => $q->where(static fn ($w) => $w->whereNull('order_id')->orWhere('order_id', '!=', $exceptOrderId)))
            ->sum('basis_amount');

        return Money::of(self::decimal($sum));
    }

    /**
     * Every member's spend in the window ending today, keyed by customer id (members with
     * no spend in it are absent).
     *
     * @return array<int, Money>
     */
    public static function all(): array
    {
        $today = DhakaDate::today();
        $rows = LoyaltyTransaction::query()->toBase()
            ->whereBetween('occurred_on', [self::from($today), $today])
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(basis_amount) as spend')
            ->pluck('spend', 'customer_id');

        $out = [];
        foreach ($rows as $customerId => $spend) {
            $out[(int) $customerId] = Money::of(self::decimal($spend));
        }

        return $out;
    }

    private static function decimal(mixed $value): string
    {
        $string = is_int($value) || is_float($value) || is_string($value) ? (string) $value : '0';
        if (! is_numeric($string)) {
            return '0';
        }

        return bcadd($string, '0', 2);
    }
}
