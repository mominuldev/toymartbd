<?php

declare(strict_types=1);

namespace App\Domain\Finance\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * These orders' `order_financials` rows were recomputed from the ledger (RefreshOrderFinancials).
 * Carries the orders' customers, so the customer aggregate projection can refresh their stored
 * lifetime value (audit FU-Q6) without Finance writing to `customers` (rule 2).
 */
final readonly class OrderFinancialsRefreshed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param  list<int>  $customerIds */
    public function __construct(public array $customerIds) {}
}
