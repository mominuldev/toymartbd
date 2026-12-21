<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use Illuminate\Support\Facades\DB;

/**
 * Holds the locations a stock write lands on, so deactivating one cannot race the write
 * (audit FU-I2). Whether a location is active is first checked by the FormRequest, but
 * that read is outside the transaction: a manager could switch the location off between
 * it and the write, and the units would land somewhere the overview and pickers no longer
 * show. The writer therefore locks the location rows FOR SHARE, in ascending id —
 * UpdateStockLocation's order — before any stock_levels lock, and re-checks `is_active`.
 * UpdateStockLocation locks the row FOR UPDATE and then checks for stock, so either the
 * write sees the location inactive and refuses, or the deactivation waits for the write
 * to commit and then refuses because the location holds stock.
 *
 * @internal for TransferStock, AdjustStock and Purchasing's ReceivePurchase
 */
final class ActiveLocationLocks
{
    /**
     * @param  list<int>  $locationIds
     * @return list<int> the ids among them that are missing or inactive, ascending (empty = all active)
     */
    public function lockShared(array $locationIds): array
    {
        $ids = array_values(array_unique($locationIds));
        sort($ids);

        $active = array_map(intval(...), DB::table('stock_locations')
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->sharedLock()
            ->get(['id', 'is_active'])
            ->filter(static fn (object $row): bool => (bool) $row->is_active)
            ->pluck('id')->all());

        return array_values(array_diff($ids, $active));
    }
}
