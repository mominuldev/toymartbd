<?php

declare(strict_types=1);

namespace App\Domain\Finance\Queries;

use App\Domain\Customer\Contracts\CustomerLifetimeValues;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** {@see CustomerLifetimeValues} from `order_financials`, the ledger's per-order projection. */
final readonly class LedgerCustomerLifetimeValues implements CustomerLifetimeValues
{
    public function forCustomers(array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }

        $out = [];
        DB::table('orders')
            ->join('order_financials', 'order_financials.order_id', '=', 'orders.id')
            ->whereIn('orders.customer_id', $customerIds)
            ->groupBy('orders.customer_id')
            ->select('orders.customer_id')
            ->selectRaw('SUM(order_financials.revenue) - SUM(order_financials.refund_amount) as lifetime_value')
            ->get()
            ->each(static function (object $row) use (&$out): void {
                $out[(int) $row->customer_id] = self::money($row->lifetime_value);
            });

        return $out;
    }

    private static function money(mixed $value): Money
    {
        return match (true) {
            is_string($value) && $value !== '' => Money::of($value),
            is_int($value) => Money::of((string) $value),
            is_float($value) => Money::of(number_format($value, 2, '.', '')),
            default => Money::zero(),
        };
    }
}
