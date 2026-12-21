<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Events\OrderFinancialsRefreshed;
use App\Domain\Finance\Services\OrderFinancialsProjector;
use Illuminate\Support\Facades\DB;

/**
 * Recompute the `order_financials` rows of these orders from the ledger, serialised per
 * order (AUDIT D-2).
 *
 * The projection is a read-compute-write. Two ledger writers for one order (on delivery,
 * revenue recognition and the courier COD fee run as separate jobs) used to each compute
 * inside their own transaction, from a snapshot without the other's uncommitted entries,
 * and the last upsert won — so the row silently drifted from the ledger. Now the ledger
 * calls this after its transaction commits, and this runs in a fresh one that first locks
 * the order rows (ascending id). The lock is a locking read, which takes no snapshot; the
 * snapshot is taken by the projector's first plain read, after the lock is granted, so it
 * holds every entry committed by an earlier holder. A later writer's own refresh runs after
 * it, so the last row written always reflects the whole ledger.
 */
final readonly class RefreshOrderFinancials
{
    public function __construct(private OrderFinancialsProjector $projector) {}

    /** @param  list<int>  $orderIds */
    public function handle(array $orderIds): void
    {
        $orderIds = array_values(array_unique($orderIds));
        if ($orderIds === []) {
            return;
        }
        sort($orderIds);

        $customerIds = DB::transaction(function () use ($orderIds): array {
            $customers = DB::table('orders')->whereIn('id', $orderIds)->orderBy('id')->lockForUpdate()->pluck('customer_id');
            $this->projector->refresh($orderIds);

            return array_values(array_unique(array_map(intval(...), array_filter($customers->all(), static fn (mixed $id): bool => $id !== null))));
        });

        // The customers' stored lifetime value follows their orders' financials (audit FU-Q6).
        if ($customerIds !== []) {
            OrderFinancialsRefreshed::dispatch($customerIds);
        }
    }
}
