<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Services;

use App\Domain\Ordering\Models\Order;
use App\Support\Money;

/**
 * What a return would refund, before it is opened — the Issue refund dialog's breakdown
 * (Figma IssueRefundDialog 829:3180). Read-only and lock-free: it prices the same way
 * InspectReturn does when the refund is actually created (RefundCalculator per line, the
 * delivery charge at most once per order, the total capped at what is still refundable on
 * captured payments), so the figure staff see is the figure the server will book. The
 * browser never adds anything up (rule 1).
 */
final readonly class ReturnQuote
{
    public function __construct(private RefundCalculator $calculator, private ReturnQuantities $quantities) {}

    /**
     * @param  array<int, int>  $lines  order item id → quantity; unknown lines and quantities
     *                                  above what is still returnable are left out
     * @return array{lines: list<array{order_item_id: int, quantity: int, amount: Money}>, goods: Money, shipping: Money, computed: Money, refundable: Money, total: Money, capped: bool}
     */
    public function quote(Order $order, array $lines, bool $refundShipping): array
    {
        $order->loadMissing('items');
        $returnable = $this->quantities->returnable($order);
        $items = $order->items->keyBy('id');

        $priced = [];
        $goods = Money::zero();
        ksort($lines);
        foreach ($lines as $itemId => $quantity) {
            $item = $items->get($itemId);
            if ($item === null || $quantity < 1 || $quantity > ($returnable[$itemId] ?? 0)) {
                continue;
            }
            $amount = $this->calculator->forUnits($order, $item, $item->quantity_refunded, $quantity);
            $priced[] = ['order_item_id' => (int) $itemId, 'quantity' => $quantity, 'amount' => $amount];
            $goods = $goods->plus($amount);
        }

        $shipping = $refundShipping && ! $this->quantities->shippingClaimed($order->id)
            ? $this->calculator->shipping($order)
            : Money::zero();
        $computed = $goods->plus($shipping);
        $refundable = $this->quantities->refundable($order->id);
        $capped = $computed->greaterThan($refundable);

        return [
            'lines' => $priced,
            'goods' => $goods,
            'shipping' => $shipping,
            'computed' => $computed,
            'refundable' => $refundable,
            'total' => $capped ? $refundable : $computed,
            'capped' => $capped,
        ];
    }
}
