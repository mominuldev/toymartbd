<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Actions;

use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Services\OrderBalance;
use App\Domain\Ordering\Services\OrderPaymentStatusResolver;
use App\Domain\Ordering\Services\OrderTransitions;
use Illuminate\Support\Facades\DB;

/**
 * Re-derive an order's payment_status and paid/due/refunded totals from its payments and
 * refunds (after a PaymentStatusChanged, a return inspection, a cancel or a courier return).
 * A full recomputation, so a replayed event is a
 * no-op; a move the state machine refuses throws — that is a bug to see, not to hide.
 */
final readonly class SyncOrderPaymentStatus
{
    public function __construct(
        private OrderTransitions $transitions,
        private OrderPaymentStatusResolver $resolver,
        private OrderBalance $balance,
    ) {}

    public function handle(int $orderId): Order
    {
        return DB::transaction(function () use ($orderId): Order {
            /** @var Order $order */
            $order = Order::query()->with(['payments', 'refunds', 'items'])->lockForUpdate()->findOrFail($orderId);
            $derived = $this->resolver->resolve($order, $this->balance->payable($order));

            $totals = [
                'paid_total' => $derived->paid,
                'refunded_total' => $derived->refunded,
                // §7.4 (audit C-3): due = max(0, grand_total − returned value − paid + refunded),
                // and nothing for an order the customer kept nothing of (OrderBalance).
                'due_total' => $this->balance->due($order, $derived->paid, $derived->refunded),
            ];

            if ($derived->status === $order->payment_status) {
                $order->forceFill($totals)->save();

                return $order;
            }

            return $this->transitions->transitionPayment($order, $derived->status, attributes: $totals);
        });
    }
}
