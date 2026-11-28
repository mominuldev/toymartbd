<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Actions;

use App\Domain\Loyalty\Enums\LoyaltyEntryType;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Domain\Loyalty\Services\LoyaltyLedger;
use App\Domain\Loyalty\Services\PointsCalculator;
use App\Support\DhakaDate;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Takes back points earned on an order that came back (Figma B · 51 "Reversed"), from
 * RefundApproved and OrderReturned (rule 2). Never more than is left to reverse on the
 * order, so a return followed by its refund — or two partial refunds — never double-count.
 *
 *   refund   floor(earned × refund ÷ basis); a refund of the whole basis takes all that is left
 *   return   everything left, plus the first-order bonus when it was credited with this order
 *
 * Reversals are not clamped at zero: a member who spent nothing can't go below zero today
 * (no redemption yet — owner decision 2026-11-28), but a balance staff deducted from could, and
 * the ledger records what happened rather than hiding it. Idempotent per refund and per order.
 * Nothing is written when there is nothing to reverse (the order never earned).
 */
final readonly class ReversePointsForOrder
{
    public function __construct(private LoyaltyLedger $ledger) {}

    public function onRefund(int $refundId, int $orderId, Money $amount, string $occurredOn): ?LoyaltyTransaction
    {
        return DB::transaction(function () use ($refundId, $orderId, $amount, $occurredOn): ?LoyaltyTransaction {
            $earned = $this->earnedRow($orderId);
            if ($earned === null) {
                return null;
            }
            $account = $this->ledger->lock($earned->customer_id);
            $key = "reverse:refund:{$refundId}";
            if ($this->ledger->exists($key)) {
                return null;
            }

            [$remainingPoints, $remainingBasis] = $this->remaining($orderId, $earned);
            $points = PointsCalculator::share($earned->points, $amount, $earned->basis_amount, $remainingPoints);
            $basis = $amount->compareTo($remainingBasis) >= 0 ? $remainingBasis : $amount;
            if ($points === 0 && $basis->isZero()) {
                return null;
            }

            return $this->ledger->append($account, LoyaltyEntryType::Reversed, -$points, $key, $occurredOn, $basis->negate(), [
                'order_id' => $orderId,
                'source_type' => 'refund',
                'source_id' => $refundId,
            ]);
        });
    }

    public function onReturn(int $orderId): ?LoyaltyTransaction
    {
        return DB::transaction(function () use ($orderId): ?LoyaltyTransaction {
            $earned = $this->earnedRow($orderId);
            if ($earned === null) {
                return null;
            }
            $account = $this->ledger->lock($earned->customer_id);
            $key = "reverse:return:{$orderId}";
            if ($this->ledger->exists($key)) {
                return null;
            }

            $on = DhakaDate::today();
            [$remainingPoints, $remainingBasis] = $this->remaining($orderId, $earned);
            $row = null;
            if ($remainingPoints > 0 || ! $remainingBasis->isZero()) {
                $row = $this->ledger->append($account, LoyaltyEntryType::Reversed, -$remainingPoints, $key, $on, $remainingBasis->negate(), [
                    'order_id' => $orderId,
                    'source_type' => 'return',
                    'source_id' => $orderId,
                ]);
            }

            $bonus = LoyaltyTransaction::query()->where('order_id', $orderId)->where('type', LoyaltyEntryType::Bonus)->first();
            $bonusKey = "reverse:bonus:{$orderId}";
            if ($bonus !== null && $bonus->points > 0 && ! $this->ledger->exists($bonusKey)) {
                $row = $this->ledger->append($account, LoyaltyEntryType::Reversed, -$bonus->points, $bonusKey, $on, null, [
                    'order_id' => $orderId,
                    'source_type' => 'return',
                    'source_id' => $orderId,
                ]);
            }

            return $row;
        });
    }

    private function earnedRow(int $orderId): ?LoyaltyTransaction
    {
        return LoyaltyTransaction::query()->where('order_id', $orderId)->where('type', LoyaltyEntryType::Earned)->first();
    }

    /**
     * Points and goods value still standing on the order: earned less what was already reversed
     * (the bonus reversal carries no basis and is excluded from points by its key).
     *
     * @return array{0: int, 1: Money}
     */
    private function remaining(int $orderId, LoyaltyTransaction $earned): array
    {
        $reversed = LoyaltyTransaction::query()
            ->where('order_id', $orderId)
            ->where('type', LoyaltyEntryType::Reversed)
            ->where('idempotency_key', 'not like', 'reverse:bonus:%')
            ->get(['points', 'basis_amount']);

        $points = $earned->points + (int) $reversed->sum('points');
        $basis = $reversed->reduce(static fn (Money $b, LoyaltyTransaction $r): Money => $b->plus($r->basis_amount), $earned->basis_amount);

        return [max(0, $points), $basis->compareTo(Money::zero()) > 0 ? $basis : Money::zero()];
    }
}
