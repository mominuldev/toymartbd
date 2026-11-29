<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Actions;

use App\Domain\Fulfilment\Actions\MarkShipmentReturned;
use App\Domain\Fulfilment\DTOs\ManualReturn;
use App\Domain\Fulfilment\Enums\FailedDeliveryReason;
use App\Domain\Fulfilment\Models\Shipment;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Exceptions\InvalidOrderTransition;
use App\Domain\Ordering\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Manual failed delivery / return to origin (RTO): staff record that a shipped parcel never
 * reached the customer and came back to the shop — for an order shipped outside the system
 * (MarkOrderShipped, no shipment row), or one whose courier never sent the return. It reuses
 * the courier-return path end to end, in ONE transaction:
 *
 *  - The order must be `shipped` (409 otherwise). A delivered order coming back is a customer
 *    return (Returns), never this.
 *  - A courier shipment holds the parcel (dispatched, can still become returned) →
 *    Fulfilment's MarkShipmentReturned: the shipment moves to `returned` with the provider's
 *    return charge, and ShipmentReturned runs RecordCourierReturn and Finance's
 *    `courier_return_charge` — exactly as a courier-reported return.
 *  - No such shipment → RecordCourierReturn directly: every unit still out comes back as
 *    `courier_return_in` at its cost snapshot (ascending variant locks), open COD payments
 *    cancelled, fulfillment and order status `returned`. Nothing was recognised (never
 *    delivered), and a courier booked outside the system has no known charge, so no ledger row
 *    is written — exactly as MarkOrderShipped writes no `courier_charge`.
 *
 * Either way the order timeline row carries the staff member, the reason code and the note.
 * Lock order is the courier path's — shipment, then order — so this never deadlocks a webhook.
 * If the order did not end up returned (a concurrent move) the whole thing rolls back as a 409.
 */
final readonly class RecordReturnToOrigin
{
    public const int NOTE_MAX = 500;

    public function __construct(
        private MarkShipmentReturned $markShipment,
        private RecordCourierReturn $courierReturn,
    ) {}

    /** @throws InvalidOrderTransition when the order is not shipped (409) */
    public function handle(Order $order, FailedDeliveryReason $reason, ?int $userId = null, ?string $note = null): Order
    {
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, self::NOTE_MAX) : null;

        return DB::transaction(function () use ($order, $reason, $userId, $note): Order {
            $current = Order::query()->findOrFail($order->id);
            self::assertShipped($current->status);

            $shipment = Shipment::query()->where('order_id', $current->id)->orderByDesc('id')->get()
                ->first(static fn (Shipment $s): bool => MarkShipmentReturned::returnable($s));

            if ($shipment !== null) {
                $this->markShipment->handle($shipment, new ManualReturn($reason, $userId, $note));
            } else {
                $this->courierReturn->handle($current->id, null, null, $userId, $reason, $note);
            }

            $returned = Order::query()->findOrFail($current->id);
            if ($returned->status !== OrderStatus::Returned) {
                throw InvalidOrderTransition::between('status', $returned->status->value, OrderStatus::Returned->value);
            }

            return $returned;
        });
    }

    private static function assertShipped(OrderStatus $status): void
    {
        if ($status !== OrderStatus::Shipped) {
            throw InvalidOrderTransition::between('status', $status->value, OrderStatus::Returned->value);
        }
    }
}
