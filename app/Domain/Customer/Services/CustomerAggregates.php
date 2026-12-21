<?php

declare(strict_types=1);

namespace App\Domain\Customer\Services;

use App\Domain\Customer\Contracts\CustomerLifetimeValues;
use App\Domain\Customer\Contracts\CustomerOrderHistory;
use App\Domain\Customer\DTOs\CustomerOrderStats;
use App\Domain\Customer\Models\Customer;
use App\Support\Money;

/**
 * The customer aggregate projection (P4-ORD-10, DATABASE-DESIGN §3.3): the only writer of
 * `orders_count`, `delivered_orders_count`, `total_spent`, `avg_order_value`,
 * `first_order_at`, `last_order_at` and `lifetime_value` (from the ledger projection, audit FU-Q6). Always a full recomputation from orders — never an
 * increment — so applying it twice, or out of order, converges on the same answer.
 */
final readonly class CustomerAggregates
{
    public function __construct(private CustomerOrderHistory $history, private CustomerLifetimeValues $values) {}

    /**
     * Recompute and write the aggregates for these customers.
     *
     * @param  list<int>  $customerIds
     * @return int customers written
     */
    public function refresh(array $customerIds): int
    {
        if ($customerIds === []) {
            return 0;
        }

        $stats = $this->history->statsFor($customerIds);
        $values = $this->values->forCustomers($customerIds);
        $written = 0;

        Customer::withTrashed()->whereKey($customerIds)->orderBy('id')->each(function (Customer $customer) use ($stats, $values, &$written): void {
            $this->write($customer, $stats[$customer->id] ?? CustomerOrderStats::none(), $values[$customer->id] ?? Money::zero());
            $written++;
        });

        return $written;
    }

    private function write(Customer $customer, CustomerOrderStats $stats, Money $lifetimeValue): void
    {
        $customer->forceFill([
            'orders_count' => $stats->ordersCount,
            'delivered_orders_count' => $stats->deliveredOrdersCount,
            'total_spent' => $stats->totalSpent,
            'avg_order_value' => $stats->averageOrderValue(),
            'lifetime_value' => $lifetimeValue,
            'first_order_at' => $stats->firstOrderAt,
            'last_order_at' => $stats->lastOrderAt,
            'aggregates_refreshed_at' => now(),
        ])->saveQuietly();
    }
}
