<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Support;

use App\Domain\Customer\Support\WalkInCustomer;
use App\Domain\Ordering\Enums\OrderStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The one definition of a customer's first order (audit FU-Q5): their earliest **non-cancelled**
 * order, timed by when it was placed (`placed_at`, falling back to `created_at`). A cancelled
 * order bought nothing, so a customer whose first order was cancelled becomes new with their
 * first real one. "New customer" in a range = first order inside it; "returning" = first order
 * before it — the same on the dashboard, sales, customer and marketing analytics, and in the
 * `customers.first_order_at` projection. The POS walk-in row is never a customer
 * ({@see WalkInCustomer}).
 */
final class FirstOrders
{
    /** When an order counts as placed, in UTC. */
    public static function placedAt(string $table = 'orders'): string
    {
        return "COALESCE({$table}.placed_at, {$table}.created_at)";
    }

    /**
     * `customer_id`, `first_at` (UTC) of each customer's first non-cancelled order.
     *
     * @param  list<int>|null  $customerIds  only these customers; null = all
     */
    public static function query(?array $customerIds = null): Builder
    {
        $query = WalkInCustomer::excludeFromOrders(DB::table('orders'), 'orders.customer_id')
            ->whereNotNull('orders.customer_id')
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->groupBy('orders.customer_id')
            ->select('orders.customer_id')
            ->selectRaw('MIN('.self::placedAt().') as first_at');

        return $customerIds === null ? $query : $query->whereIn('orders.customer_id', $customerIds);
    }
}
