<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Services;

use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Enums\ReturnStatus;
use App\Domain\Ordering\Models\Order;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * What a customer still owes on an order — DATABASE-DESIGN §7.4 (audit C-3, owner decision
 * 2026-12-21: returned goods reduce what is owed first):
 *
 *   owed = grand_total − returned value          (0 for an order cancelled, or returned
 *                                                 without ever being delivered — they kept
 *                                                 nothing)
 *   due  = max(0, owed − paid + refunded)
 *
 *   returned value = Σ per line the units' share of the goods paid (RefundCalculator,
 *                    cumulative, so a fully returned line counts exactly its net) over the
 *                    units of INSPECTED customer returns, plus the delivery charge once if
 *                    an inspected return claimed it back.
 *
 * Computed from the returns themselves, so it needs no stored column and is right for
 * returns inspected before this rule existed. A refund is owed only when the customer paid
 * more than they now owe ({@see self::excess()}).
 */
final readonly class OrderBalance
{
    public function __construct(private RefundCalculator $calculator) {}

    /** The value of the goods the customer sent back (and the delivery charge, if given back). */
    public function returnedValue(Order $order): Money
    {
        $inspected = [ReturnStatus::Inspected->value, ReturnStatus::Closed->value];

        $units = DB::table('order_return_items')
            ->join('order_returns', 'order_returns.id', '=', 'order_return_items.order_return_id')
            ->where('order_returns.order_id', $order->id)
            ->whereIn('order_returns.status', $inspected)
            ->whereNotNull('order_return_items.quantity_resellable')
            ->groupBy('order_return_items.order_item_id')
            ->selectRaw('order_return_items.order_item_id as item_id, SUM(order_return_items.quantity) as units')
            ->pluck('units', 'item_id');

        $value = Money::zero();
        if ($units->isNotEmpty()) {
            foreach ($order->items as $item) {
                $n = (int) ($units[$item->id] ?? 0);
                if ($n > 0) {
                    $value = $value->plus($this->calculator->forUnits($order, $item, 0, min($n, $item->quantity)));
                }
            }
        }

        return $this->shippingCredited($order->id) ? $value->plus($this->calculator->shipping($order)) : $value;
    }

    /** True once an inspected return claimed the delivery charge back (counted at most once). */
    public function shippingCredited(int $orderId): bool
    {
        return DB::table('order_returns')
            ->where('order_id', $orderId)
            ->whereIn('status', [ReturnStatus::Inspected->value, ReturnStatus::Closed->value])
            ->where('refund_shipping', true)
            ->exists();
    }

    /** grand_total − returned value: the price of what the customer kept. */
    public function payable(Order $order): Money
    {
        $payable = $order->grand_total->minus($this->returnedValue($order));

        return $payable->isNegative() ? Money::zero() : $payable;
    }

    /** What the customer owes for what they kept, before any payment. */
    public function owed(Order $order): Money
    {
        if ($order->status === OrderStatus::Cancelled
            || ($order->status === OrderStatus::Returned && $order->delivered_at === null)) {
            return Money::zero();
        }

        return $this->payable($order);
    }

    /** max(0, owed − paid + refunded). */
    public function due(Order $order, Money $paid, Money $refunded): Money
    {
        $due = $this->owed($order)->minus($paid)->plus($refunded);

        return $due->isNegative() ? Money::zero() : $due;
    }

    /**
     * What the customer paid beyond what they now owe and is not yet claimed by a refund:
     * max(0, captured − owed − Σ refunds not rejected). The most a new refund may be.
     */
    public function excess(Order $order, Money $captured, Money $claimed): Money
    {
        $excess = $captured->minus($this->owed($order))->minus($claimed);

        return $excess->isNegative() ? Money::zero() : $excess;
    }
}
