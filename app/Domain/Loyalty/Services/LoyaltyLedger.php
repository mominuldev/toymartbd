<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Services;

use App\Domain\Loyalty\Enums\AdjustmentReason;
use App\Domain\Loyalty\Enums\LoyaltyEntryType;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The only writer of `loyalty_transactions` and `loyalty_accounts` (rule 8). Must run inside
 * an Action's transaction (rule 3): {@see lock()} takes the member's account row FOR UPDATE,
 * then {@see append()} inserts the row with its `balance_after` and moves the projection in
 * the same transaction, so the invariant "balance = Σ points" holds at every commit.
 */
final class LoyaltyLedger
{
    /** The member's account, created on first use, locked for the rest of the transaction. */
    public function lock(int $customerId): LoyaltyAccount
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('LoyaltyLedger must run inside an Action\'s transaction (rule 3).');
        }

        LoyaltyAccount::query()->insertOrIgnore([
            'customer_id' => $customerId,
            'points_balance' => 0,
            'points_earned' => 0,
            'points_reversed' => 0,
            'points_adjusted' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return LoyaltyAccount::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();
    }

    public function exists(string $idempotencyKey): bool
    {
        return LoyaltyTransaction::query()->where('idempotency_key', $idempotencyKey)->exists();
    }

    /**
     * @param  array{order_id?: int|null, source_type?: string|null, source_id?: int|null, tier_code?: string|null, multiplier?: string|null, reason?: AdjustmentReason|null, note?: string|null, created_by?: int|null}  $context
     */
    public function append(
        LoyaltyAccount $account,
        LoyaltyEntryType $type,
        int $points,
        string $idempotencyKey,
        string $occurredOn,
        ?Money $basis = null,
        array $context = [],
    ): LoyaltyTransaction {
        $balance = $account->points_balance + $points;

        $row = LoyaltyTransaction::query()->create([
            'customer_id' => $account->customer_id,
            'type' => $type,
            'points' => $points,
            'balance_after' => $balance,
            'basis_amount' => $basis ?? Money::zero(),
            'order_id' => $context['order_id'] ?? null,
            'source_type' => $context['source_type'] ?? null,
            'source_id' => $context['source_id'] ?? null,
            'idempotency_key' => $idempotencyKey,
            'tier_code' => $context['tier_code'] ?? null,
            'multiplier' => $context['multiplier'] ?? null,
            'reason' => $context['reason'] ?? null,
            'note' => $context['note'] ?? null,
            'created_by' => $context['created_by'] ?? null,
            'occurred_on' => $occurredOn,
        ]);

        $account->points_balance = $balance;
        match ($type) {
            LoyaltyEntryType::Earned, LoyaltyEntryType::Bonus => $account->points_earned += $points,
            LoyaltyEntryType::Reversed => $account->points_reversed += -$points,
            LoyaltyEntryType::Adjusted => $account->points_adjusted += $points,
        };
        $account->last_activity_at = now();
        $account->save();

        return $row;
    }
}
