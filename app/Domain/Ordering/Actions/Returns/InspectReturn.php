<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Actions\Returns;

use App\Domain\Inventory\Actions\RestockReturnedItems;
use App\Domain\Inventory\Queries\SaleLocation;
use App\Domain\Ordering\Actions\SyncOrderPaymentStatus;
use App\Domain\Ordering\Enums\FulfillmentStatus;
use App\Domain\Ordering\Enums\OrderEventType;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Enums\ReturnStatus;
use App\Domain\Ordering\Events\ReturnInspected;
use App\Domain\Ordering\Exceptions\ReturnNotAllowed;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderEvent;
use App\Domain\Ordering\Models\OrderItem;
use App\Domain\Ordering\Models\OrderReturn;
use App\Domain\Ordering\Services\OrderBalance;
use App\Domain\Ordering\Services\OrderDispatcher;
use App\Domain\Ordering\Services\OrderTransitions;
use App\Domain\Ordering\Services\RefundCalculator;
use App\Domain\Ordering\Services\ReturnQuantities;
use App\Domain\Payment\Enums\RefundStatus;
use App\Domain\Payment\Enums\RefundType;
use App\Domain\Payment\Models\Refund;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Support\DhakaDate;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inspect a return (DATABASE-DESIGN §4.7, PRD I-11) — the step where goods, stock, the
 * order and the money owed all move, in one transaction:
 *
 *   lock the order (FOR UPDATE), then the return →
 *   record resellable / damaged per line (they must add up to what came back) →
 *   order_items.quantity_returned += n →
 *   Inventory RestockReturnedItems: customer_return_in for every unit, damage_out for the
 *     damaged ones, at the line's snapshot cost (levels locked in ascending variant id), at
 *     the location the sale's goods left from (a POS sale's branch) →
 *   order status → partially_returned, or returned once every unit is back; fulfilment →
 *     returned with it →
 *   a refund in `requested` for the server-computed amount (RefundCalculator: the units'
 *     share of the goods paid, plus the delivery charge if claimed), capped at what the
 *     customer paid beyond what they still owe for the goods they kept (OrderBalance —
 *     returned goods reduce the due first, audit C-3), with refund_items and an
 *     audit_sensitive row. Nothing paid beyond that → no refund, the return closes →
 *   the order's due_total / payment_status re-derived (SyncOrderPaymentStatus).
 *
 * ReturnInspected (after commit) lets Finance reverse COGS at the snapshot cost (rule 7),
 * write the damaged units off, and reverse the revenue of the part credited against the
 * due (`creditedAmount`; the refunded part is reversed when the refund is approved).
 */
final readonly class InspectReturn
{
    public function __construct(
        private RestockReturnedItems $restock,
        private OrderTransitions $transitions,
        private RefundCalculator $calculator,
        private ReturnQuantities $quantities,
        private SaleLocation $saleLocation,
        private OrderBalance $balance,
        private SyncOrderPaymentStatus $syncPayment,
    ) {}

    /**
     * @param  array<int, array{resellable: int, damaged: int}>  $inspection  order item id → result
     *
     * @throws ValidationException
     * @throws ReturnNotAllowed
     */
    public function handle(OrderReturn $return, array $inspection, ?int $userId = null, ?string $note = null): OrderReturn
    {
        return DB::transaction(function () use ($return, $inspection, $userId, $note): OrderReturn {
            /** @var Order $order */
            $order = Order::query()->with('items')->lockForUpdate()->findOrFail($return->order_id);
            /** @var OrderReturn $locked */
            $locked = OrderReturn::query()->with('items')->lockForUpdate()->findOrFail($return->id);

            if (! $locked->status->canTransitionTo(ReturnStatus::Inspected)) {
                throw ReturnNotAllowed::returnStatus($locked->number, $locked->status->value, ReturnStatus::Inspected->value);
            }

            $errors = [];
            foreach ($locked->items->values() as $i => $line) {
                $result = $inspection[$line->order_item_id] ?? null;
                if ($result === null || $result['resellable'] < 0 || $result['damaged'] < 0
                    || $line->quantity !== $result['resellable'] + $result['damaged']) {
                    $errors["items.{$i}.resellable"] = __('returns.inspection_mismatch', ['quantity' => $line->quantity]);
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            /** @var array<int, OrderItem> $items */
            $items = $order->items->keyBy('id')->all();
            $restock = [];
            $returnedCost = Money::zero();
            $damagedCost = Money::zero();
            $goods = Money::zero();
            $refundLines = [];

            foreach ($locked->items as $line) {
                $item = $items[$line->order_item_id];
                ['resellable' => $resellable, 'damaged' => $damaged] = $inspection[$line->order_item_id];

                $line->quantity_resellable = $resellable;
                $line->quantity_damaged = $damaged;
                $line->save();

                $amount = $this->calculator->forUnits($order, $item, $item->quantity_refunded, $line->quantity);
                $refundLines[$item->id] = ['quantity' => $line->quantity, 'amount' => $amount];
                $goods = $goods->plus($amount);

                $returnedCost = $returnedCost->plus($item->cogs($line->quantity));
                $damagedCost = $damagedCost->plus($item->cogs($damaged));

                if ($item->variant_id !== null) {
                    $restock[] = [
                        'variant_id' => $item->variant_id,
                        'resellable' => $resellable,
                        'damaged' => $damaged,
                        'unit_cost' => $item->cost_price_snapshot,
                    ];
                }

                $item->quantity_returned += $line->quantity;
                $item->save();
            }

            // Back in where the sale took the goods from (a POS sale: its branch — audit C-2).
            $this->restock->handle($restock, OrderReturn::REFERENCE_TYPE, $locked->id, $userId, $this->saleLocation->of(OrderDispatcher::STOCK_REFERENCE, $order->id));

            [$refund, $credited] = $this->openRefund($order, $locked, $goods, $refundLines, $userId);

            $locked->status = $refund === null ? ReturnStatus::Closed : ReturnStatus::Inspected;
            $locked->inspected_by = $userId;
            $locked->inspected_at = now();
            $locked->closed_at = $refund === null ? now() : null;
            $locked->refund_id = $refund?->id;
            $locked->note = $note !== null && trim($note) !== '' ? trim($note) : $locked->note;
            $locked->save();

            $this->moveOrder($order, $locked, $userId);
            // due_total and payment_status now count the returned goods (§7.4, audit C-3).
            $this->syncPayment->handle($order->id);

            OrderEvent::query()->create([
                'order_id' => $order->id,
                'type' => OrderEventType::ReturnInspected,
                'description' => $locked->number,
                'meta' => [
                    'return_id' => $locked->id,
                    'refund_id' => $refund?->id,
                    'refund_amount' => $refund?->amount->toDecimal(),
                ],
                'user_id' => $userId,
                'is_customer_visible' => false,
            ]);

            ReturnInspected::dispatch(
                $locked->id,
                $order->id,
                $returnedCost->toDecimal(),
                $damagedCost->toDecimal(),
                DhakaDate::today(),
                $order->delivered_at !== null,
                $refund?->id,
                $credited->toDecimal(),
            );

            return $locked->load(['items', 'refund.items']);
        });
    }

    /**
     * Returned goods reduce what is owed first (audit C-3, owner decision 2026-12-21): a refund
     * is only owed for what the customer paid beyond what they now owe for the goods they kept.
     * The rest of the return's value is credited against the due — returned as the second
     * element, for Finance to reverse that revenue without moving cash (rule 10).
     *
     * @param  array<int, array{quantity: int, amount: Money}>  $lines
     * @return array{0: Refund|null, 1: Money} the refund, and the value credited against the due
     */
    private function openRefund(Order $order, OrderReturn $return, Money $goods, array $lines, ?int $userId): array
    {
        $payment = $this->quantities->capturedPayment($order->id);
        $shipping = $return->refund_shipping && ! $this->shippingRefunded($order->id) && ! $this->balance->shippingCredited($order->id)
            ? $this->calculator->shipping($order)
            : Money::zero();
        $computed = $goods->plus($shipping);
        $refundable = $this->quantities->refundable($order->id);

        // What the customer owes once these goods are back (this return is not inspected yet,
        // so OrderBalance does not count it), and what they paid beyond that.
        $owedBefore = $this->balance->owed($order);
        $owedAfter = $owedBefore->greaterThan($computed) ? $owedBefore->minus($computed) : Money::zero();
        $excess = $refundable->minus($owedAfter);
        $owing = $excess->isNegative() ? Money::zero() : $excess;

        if ($payment === null || $owing->isZero() || $computed->isZero()) {
            return [null, $computed];
        }

        $capped = $computed->greaterThan($owing);
        $amount = $capped ? $owing : $computed;
        $everythingBack = $order->items->every(static fn (OrderItem $i): bool => $i->quantity_returned >= $i->quantity);

        $refund = Refund::query()->create([
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'amount' => $amount,
            'shipping_amount' => $capped && $shipping->greaterThan($amount) ? $amount : $shipping,
            'reason' => mb_substr($return->number.' · '.$return->reason->value.($return->reason_note !== null ? ' — '.$return->reason_note : ''), 0, 500),
            'type' => $everythingBack && $amount->equals($refundable) ? RefundType::Full : RefundType::Partial,
            'method' => $payment->method,
            'status' => RefundStatus::Requested,
            'restock' => $return->items->contains(static fn ($l): bool => ($l->quantity_resellable ?? 0) > 0),
            'requested_by' => $userId,
            'note' => $capped ? "Capped at the ৳{$owing} paid beyond what is still owed (computed ৳{$computed}; the rest is credited against the due)." : null,
        ]);

        foreach ($lines as $itemId => $line) {
            $refund->items()->create(['order_item_id' => $itemId, 'quantity' => $line['quantity'], 'amount' => $line['amount']]);
            OrderItem::query()->whereKey($itemId)->increment('quantity_refunded', $line['quantity']);
        }

        AuditSensitive::query()->create([
            'user_id' => $userId,
            'action' => AuditAction::RefundCreated,
            'model_type' => $refund->getMorphClass(),
            'model_id' => $refund->id,
            'before' => null,
            'after' => ['order_id' => $order->id, 'amount' => $amount->toDecimal(), 'return' => $return->number],
        ]);

        return [$refund, $computed->minus($amount)];
    }

    private function shippingRefunded(int $orderId): bool
    {
        return Refund::query()->where('order_id', $orderId)
            ->where('status', '!=', RefundStatus::Rejected->value)
            ->where('shipping_amount', '>', 0)
            ->exists();
    }

    private function moveOrder(Order $order, OrderReturn $return, ?int $userId): void
    {
        $order->load('items');
        $everythingBack = $order->items->every(static fn (OrderItem $i): bool => $i->quantity_returned >= $i->quantity);
        $target = $everythingBack ? OrderStatus::Returned : OrderStatus::PartiallyReturned;

        if ($order->status !== $target) {
            $order = $this->transitions->transition(
                $order, $target, $userId,
                attributes: ['return_reason' => $return->reason->value],
                meta: ['return_id' => $return->id],
                description: $return->number,
            );
        }

        // A delivered order is fulfilled; one the dispatch flow never marked (no courier
        // integration yet) cannot move to returned, and is left for that flow to settle.
        if ($everythingBack && $order->fulfillment_status !== FulfillmentStatus::Returned
            && $order->fulfillment_status->canTransitionTo(FulfillmentStatus::Returned)) {
            $this->transitions->transitionFulfillment($order, FulfillmentStatus::Returned, $userId);
        }
    }
}
