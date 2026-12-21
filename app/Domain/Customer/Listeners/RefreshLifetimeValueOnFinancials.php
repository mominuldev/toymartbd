<?php

declare(strict_types=1);

namespace App\Domain\Customer\Listeners;

use App\Domain\Customer\Actions\RefreshCustomerAggregates;
use App\Domain\Finance\Events\OrderFinancialsRefreshed;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Keeps `customers.lifetime_value` current (audit FU-Q6): when an order's financials change
 * (delivery, refund, return), its customer's aggregates are recomputed — a full recomputation,
 * so duplicates and reordering are harmless, like {@see RefreshAggregatesOnOrderChange}.
 */
final readonly class RefreshLifetimeValueOnFinancials implements ShouldQueue
{
    public function __construct(private RefreshCustomerAggregates $refresh) {}

    public function viaQueue(): string
    {
        return 'realtime';
    }

    public function handle(OrderFinancialsRefreshed $event): void
    {
        foreach ($event->customerIds as $customerId) {
            $this->refresh->handle($customerId);
        }
    }
}
