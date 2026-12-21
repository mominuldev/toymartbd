<?php

declare(strict_types=1);

namespace App\Domain\Customer\Contracts;

use App\Support\Money;

/**
 * Lifetime value per customer from the ledger projection (rule 10): Σ order_financials.revenue −
 * Σ refund_amount over their orders. Implemented by Finance, which owns `order_financials`; the
 * customer aggregate projection stores it as `customers.lifetime_value` (audit FU-Q6).
 */
interface CustomerLifetimeValues
{
    /**
     * @param  list<int>  $customerIds
     * @return array<int, Money> keyed by customer id; a customer with no financials row is absent
     */
    public function forCustomers(array $customerIds): array;
}
