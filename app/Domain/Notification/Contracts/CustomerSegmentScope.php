<?php

declare(strict_types=1);

namespace App\Domain\Notification\Contracts;

use Illuminate\Database\Query\Builder;

/**
 * Narrows a query over `customers` by the RFM segment and the ledger lifetime value, so a
 * retargeting audience uses exactly the definition the Customers list and the analytics page
 * use. Reporting implements it (CustomerSegmentSql + CustomerLedgerValues): one definition,
 * no copy in Notification. Pass the base query (`$eloquent->getQuery()`).
 */
interface CustomerSegmentScope
{
    /** Only customers in this segment (`lapsed`, `at_risk`, `vip`, `new`, `active`, `no_orders`). */
    public function whereSegment(Builder $customers, string $segment): void;

    /** Only customers whose delivered lifetime value (revenue − refunds) is at least this decimal. */
    public function whereLifetimeValueAtLeast(Builder $customers, string $minimum): void;

    /** The VIP lifetime-value threshold, a decimal string (config/customers.php). */
    public function vipMinimum(): string;
}
