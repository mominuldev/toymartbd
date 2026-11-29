<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Actions;

use App\Domain\Fulfilment\Actions\MarkShipmentReturned;
use App\Domain\Fulfilment\DTOs\ManualReturn;
use App\Domain\Fulfilment\Enums\FailedDeliveryReason;
use App\Domain\Fulfilment\Models\Shipment;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Events\ManualReturnChargeEntered;
use App\Domain\Ordering\Exceptions\InvalidOrderTransition;
use App\Domain\Ordering\Models\Order;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
 * The courier's return charge staff may type (owner decision 2026-11-29), `$returnCharge`:
 *
 *  - No shipment → a charge above zero is booked as a `courier_return_charge` exactly as a
 *    courier return's (Finance, after commit, on ManualReturnChargeEntered: out, recognised,
 *    cash, source `order_courier_return`). Zero or none → no ledger row, as before.
 *  - A shipment whose provider rate card sets a return charge → any typed value is refused
 *    (422 on `return_charge`): the rate card is the record the courier bills against and what
 *    a settlement reconciles to, so a typed figure must not silently replace it — correct the
 *    rate card instead. A rate card with no return charge (zero) → the typed charge becomes
 *    the shipment's `return_charge` and is booked through the shipment, as any courier return.
 *
 * Either way the order timeline row carries the staff member, the reason code, the note and
 * any typed charge (`entered_return_charge`).
 * Lock order is the courier path's — shipment, then order — so this never deadlocks a webhook.
 * If the order did not end up returned (a concurrent move) the whole thing rolls back as a 409.
 */
final readonly class RecordReturnToOrigin
{
    public const int NOTE_MAX = 500;

    /** The highest courier return charge staff may type — far above any real rate card. */
    public const string RETURN_CHARGE_MAX = '5000.00';

    public function __construct(
        private MarkShipmentReturned $markShipment,
        private RecordCourierReturn $courierReturn,
    ) {}

    /**
     * @throws InvalidOrderTransition when the order is not shipped (409)
     * @throws ValidationException when a typed return charge meets a rate-card charge (422)
     */
    public function handle(Order $order, FailedDeliveryReason $reason, ?int $userId = null, ?string $note = null, ?Money $returnCharge = null): Order
    {
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, self::NOTE_MAX) : null;
        if ($returnCharge !== null && ($returnCharge->isNegative() || $returnCharge->greaterThan(Money::of(self::RETURN_CHARGE_MAX)))) {
            throw ValidationException::withMessages(['return_charge' => __('orders.rto.return_charge_max', ['max' => self::RETURN_CHARGE_MAX])]);
        }

        return DB::transaction(function () use ($order, $reason, $userId, $note, $returnCharge): Order {
            $current = Order::query()->findOrFail($order->id);
            self::assertShipped($current->status);

            $shipment = self::returnableShipment($current->id);

            if ($shipment !== null) {
                $shipment->loadMissing('provider');
                $rateCard = $shipment->provider->return_charge;
                if ($returnCharge !== null && ! $rateCard->isZero()) {
                    throw ValidationException::withMessages(['return_charge' => __('orders.rto.return_charge_set_by_rate_card', ['amount' => $rateCard->toDecimal()])]);
                }
                $this->markShipment->handle($shipment, new ManualReturn($reason, $userId, $note, $returnCharge));
            } else {
                $this->courierReturn->handle($current->id, null, null, $userId, $reason, $note, $returnCharge);
            }

            $returned = Order::query()->findOrFail($current->id);
            if ($returned->status !== OrderStatus::Returned) {
                throw InvalidOrderTransition::between('status', $returned->status->value, OrderStatus::Returned->value);
            }

            // Booked by Finance after commit; the ledger key (one per order) makes a replay a no-op.
            if ($shipment === null && $returnCharge !== null && ! $returnCharge->isZero()) {
                ManualReturnChargeEntered::dispatch(
                    $returned->id, $returned->number, $returnCharge->toDecimal(),
                    ($returned->returned_at ?? now())->toIso8601String(), $userId,
                );
            }

            return $returned;
        });
    }

    /**
     * Whether staff may type the courier's return charge for this order now: it has no courier
     * shipment holding the parcel, or that shipment's rate card sets no return charge.
     */
    public static function acceptsReturnCharge(int $orderId): bool
    {
        $shipment = self::returnableShipment($orderId);

        return $shipment === null || $shipment->provider->return_charge->isZero();
    }

    /** The order's latest courier shipment that holds the parcel and can still become returned. */
    private static function returnableShipment(int $orderId): ?Shipment
    {
        return Shipment::query()->with('provider')->where('order_id', $orderId)->orderByDesc('id')->get()
            ->first(static fn (Shipment $s): bool => MarkShipmentReturned::returnable($s));
    }

    private static function assertShipped(OrderStatus $status): void
    {
        if ($status !== OrderStatus::Shipped) {
            throw InvalidOrderTransition::between('status', $status->value, OrderStatus::Returned->value);
        }
    }
}
