<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Actions;

use App\Domain\Fulfilment\DTOs\CourierStatusResult;
use App\Domain\Fulfilment\DTOs\ManualReturn;
use App\Domain\Fulfilment\Enums\ShipmentStatus;
use App\Domain\Fulfilment\Exceptions\ShipmentNotReturnable;
use App\Domain\Fulfilment\Models\Shipment;
use Illuminate\Support\Facades\DB;

/**
 * Staff record that a courier parcel failed delivery and came back to the shop, because the
 * courier never sent the return (no webhook, no poll result). It is NOT a second
 * implementation: in ONE transaction it locks the shipment, refuses one that no courier
 * holds for a dispatched order (409), and applies `returned` through ApplyCourierStatus with
 * source `manual` — so the return charge comes from the provider's rate card, ShipmentReturned
 * restocks (`courier_return_in`) and returns the order, and Finance books
 * `courier_return_charge` (reversing revenue only if it had been recognised), exactly as for a
 * courier-reported return. The courier history row carries source `manual` and raw status
 * `manual_return`.
 */
final readonly class MarkShipmentReturned
{
    public const string RAW_STATUS = 'manual_return';

    public function __construct(private ApplyCourierStatus $apply) {}

    /** @throws ShipmentNotReturnable */
    public function handle(Shipment $shipment, ManualReturn $manual): Shipment
    {
        return DB::transaction(function () use ($shipment, $manual): Shipment {
            /** @var Shipment $locked */
            $locked = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);
            if (! self::returnable($locked)) {
                throw ShipmentNotReturnable::for($locked->number, $locked->status);
            }

            return $this->apply->handle(
                $locked,
                new CourierStatusResult(ShipmentStatus::Returned, self::RAW_STATUS, now()->toImmutable()),
                'manual',
                $manual,
            );
        });
    }

    /** A dispatched shipment (the order shipped against it) whose status can still become returned. */
    public static function returnable(Shipment $shipment): bool
    {
        return $shipment->isDispatched() && $shipment->status->canTransitionTo(ShipmentStatus::Returned);
    }
}
