<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Queries\Customers;

use App\Domain\Notification\Contracts\CustomerSegmentScope;
use Illuminate\Database\Query\Builder;

/**
 * {@see CustomerSegmentScope} over the same SQL the Customers list uses
 * ({@see CustomerSegmentSql}, {@see CustomerLedgerValues}) — a retargeting audience can never
 * disagree with the segment tag staff see on a customer.
 */
final readonly class CustomerSegmentScopeQuery implements CustomerSegmentScope
{
    public function whereSegment(Builder $customers, string $segment): void
    {
        [$sql, $bindings] = CustomerSegmentSql::make()->expression();

        $customers->whereIn('customers.id', static function (Builder $inner) use ($sql, $bindings, $segment): void {
            $inner->from('customers')
                ->leftJoinSub(CustomerLedgerValues::subquery(), 'ltv', 'ltv.customer_id', '=', 'customers.id')
                ->select('customers.id')
                ->whereRaw("({$sql}) = ?", [...$bindings, $segment]);
        });
    }

    public function whereLifetimeValueAtLeast(Builder $customers, string $minimum): void
    {
        $customers->whereIn('customers.id', static function (Builder $inner) use ($minimum): void {
            $inner->fromSub(CustomerLedgerValues::subquery(), 'ltv')
                ->select('ltv.customer_id')
                ->whereRaw('ltv.lifetime_value >= CAST(? AS DECIMAL(14,2))', [$minimum]);
        });
    }

    public function vipMinimum(): string
    {
        return CustomerSegmentSql::make()->thresholds()->vipMinLifetimeValue->toDecimal();
    }
}
