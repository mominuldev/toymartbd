<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Actions;

use App\Domain\Fulfilment\Enums\FailedDeliveryReason;
use App\Domain\Inventory\Actions\RestockCourierReturn;
use App\Domain\Inventory\Queries\SaleLocation;
use App\Domain\Ordering\Enums\FulfillmentStatus;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Services\OrderDispatcher;
use App\Domain\Ordering\Services\OrderTransitions;
use App\Domain\Payment\Services\PaymentTransitions;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Courier return — shipped, then refused or undeliverable (DATABASE-DESIGN §4.4). Reached
 * through Fulfilment's ShipmentReturned event, nested in ApplyCourierStatus's transaction:
 *
 *   lock the order → every unit still out (quantity_shipped − quantity_returned) comes back
 *   as `courier_return_in` at its cost snapshot (Inventory's RestockCourierReturn) →
 *   quantity_returned → open COD payments cancelled (nothing was collected) and the order's
 *   payment status re-derived → fulfillment_status returned → status returned + returned_at.
 *
 * The ledger side (courier_return_charge, and reversing revenue only if it had been
 * recognised) is Finance's queued listener on the same event. Risk/customer counters
 * refresh from the OrderStatusTransition listeners. An order already returned is a no-op
 * (a replayed event); an order in a state with no courier return (never shipped) is logged
 * and left for staff, never forced.
 *
 * Also the manual return to origin (RecordReturnToOrigin): staff record that a parcel came
 * back — with the shipment for a courier booking the courier never reported, or without one
 * for an order shipped outside the system (no shipment row; a return charge only if typed). The
 * timeline row then carries `manual`, the `failed_delivery_reason`, the staff member, the note
 * and — when staff typed one — `entered_return_charge` (owner decision 2026-11-29; booked by
 * Finance, never here); `courier_return` stays true so Invoicing credits it exactly as a
 * courier return.
 */
final readonly class RecordCourierReturn
{
    public function __construct(
        private OrderTransitions $transitions,
        private RestockCourierReturn $restock,
        private PaymentTransitions $payments,
        private SyncOrderPaymentStatus $syncPayment,
        private SaleLocation $saleLocation,
    ) {}

    public function handle(
        int $orderId,
        ?int $shipmentId,
        ?string $shipmentNumber,
        ?int $userId = null,
        ?FailedDeliveryReason $reason = null,
        ?string $note = null,
        ?Money $enteredReturnCharge = null,
    ): ?Order {
        return DB::transaction(function () use ($orderId, $shipmentId, $shipmentNumber, $userId, $reason, $note, $enteredReturnCharge): ?Order {
            /** @var Order $locked */
            $locked = Order::query()->with('items')->lockForUpdate()->findOrFail($orderId);

            if ($locked->status === OrderStatus::Returned) {
                return $locked;
            }
            if (! $locked->status->canTransitionTo(OrderStatus::Returned) || $locked->status === OrderStatus::PartiallyReturned) {
                Log::warning('courier.return.order_not_returnable', ['order_id' => $locked->id, 'shipment_id' => $shipmentId, 'status' => $locked->status->value]);

                return null;
            }

            $lines = [];
            $returned = [];
            foreach ($locked->items as $item) {
                $out = $item->quantity_shipped - $item->quantity_returned;
                if ($out <= 0) {
                    continue;
                }
                if ($item->variant_id !== null) {
                    $lines[] = ['variant_id' => $item->variant_id, 'quantity' => $out, 'unit_cost' => $item->cost_price_snapshot];
                    $returned[] = ['variant_id' => $item->variant_id, 'quantity' => $out];
                }
                $item->quantity_returned += $out;
                $item->save();
            }
            $this->restock->handle($lines, OrderDispatcher::STOCK_REFERENCE, $locked->id, $userId, $this->saleLocation->of(OrderDispatcher::STOCK_REFERENCE, $locked->id));

            if ($locked->status === OrderStatus::Shipped && $this->payments->cancelOpen($locked->id, 'courier_return') !== []) {
                $locked = $this->syncPayment->handle($locked->id);
            }

            if ($locked->fulfillment_status->canTransitionTo(FulfillmentStatus::Returned)) {
                $this->transitions->transitionFulfillment($locked, FulfillmentStatus::Returned, $userId);
            }

            $this->transitions->transition($locked, OrderStatus::Returned, $userId, meta: array_filter([
                'courier_return' => true,
                'manual' => $reason !== null ? true : null,
                'failed_delivery_reason' => $reason?->value,
                'shipment_id' => $shipmentId,
                'shipment_number' => $shipmentNumber,
                'restocked' => $returned,
                // The courier's return charge as staff typed it (who: the row's user_id).
                'entered_return_charge' => $enteredReturnCharge?->toDecimal(),
            ], static fn (mixed $v): bool => $v !== null), description: $note);

            // Returned undelivered: the customer owes nothing (§7.4). Money already taken gets a
            // refund from OpenRefundForUndeliveredOrder after commit (audit C-1).
            return $this->syncPayment->handle($locked->id);
        });
    }
}
