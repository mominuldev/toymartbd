<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Actions;

use App\Domain\Loyalty\Enums\LoyaltyEntryType;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds every `loyalty_accounts` row from the ledger (rule 8: current state is a rebuildable
 * projection). Safe to run at any time; returns the number of members rebuilt.
 */
final readonly class RebuildLoyaltyAccounts
{
    public function handle(): int
    {
        return DB::transaction(function (): int {
            $rows = LoyaltyTransaction::query()->toBase()
                ->groupBy('customer_id')
                ->selectRaw('customer_id')
                ->selectRaw('SUM(points) as balance')
                ->selectRaw("SUM(CASE WHEN type IN ('".LoyaltyEntryType::Earned->value."', '".LoyaltyEntryType::Bonus->value."') THEN points ELSE 0 END) as earned")
                ->selectRaw("SUM(CASE WHEN type = '".LoyaltyEntryType::Reversed->value."' THEN -points ELSE 0 END) as reversed")
                ->selectRaw("SUM(CASE WHEN type = '".LoyaltyEntryType::Adjusted->value."' THEN points ELSE 0 END) as adjusted")
                ->selectRaw('MAX(created_at) as last_at')
                ->get();

            foreach ($rows as $row) {
                /** @var object{customer_id: int|string, balance: int|string|null, earned: int|string|null, reversed: int|string|null, adjusted: int|string|null, last_at: string|null} $row */
                LoyaltyAccount::query()->updateOrCreate(['customer_id' => (int) $row->customer_id], [
                    'points_balance' => (int) $row->balance,
                    'points_earned' => (int) $row->earned,
                    'points_reversed' => (int) $row->reversed,
                    'points_adjusted' => (int) $row->adjusted,
                    'last_activity_at' => $row->last_at,
                ]);
            }

            return $rows->count();
        });
    }
}
