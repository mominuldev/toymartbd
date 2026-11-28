<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Services;

use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Models\LoyaltyTransaction;

/**
 * The points ledger's correctness invariant, like stock movements = stock levels: every
 * member's `points_balance` equals the sum of their ledger rows, and their latest row's
 * `balance_after` equals it too. A mismatch means a code path bypassed LoyaltyLedger.
 */
final class LoyaltyInvariant
{
    /** @return list<int> customer ids whose projection disagrees with the ledger */
    public static function violations(): array
    {
        $sums = LoyaltyTransaction::query()->toBase()->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(points) as total, MAX(id) as last_id')->get()->keyBy('customer_id');
        $lastBalances = LoyaltyTransaction::query()->whereIn('id', $sums->pluck('last_id')->all())->pluck('balance_after', 'customer_id');
        $accounts = LoyaltyAccount::query()->pluck('points_balance', 'customer_id');

        $bad = [];
        foreach ($accounts as $customerId => $balance) {
            $total = (int) ($sums[$customerId]->total ?? 0);
            $last = (int) ($lastBalances[$customerId] ?? 0);
            if ($total !== (int) $balance || $last !== (int) $balance) {
                $bad[] = (int) $customerId;
            }
        }
        foreach ($sums->keys() as $customerId) {
            if (! $accounts->has($customerId)) {
                $bad[] = (int) $customerId;
            }
        }

        return array_values(array_unique($bad));
    }
}
