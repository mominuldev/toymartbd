<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\DTOs;

use App\Domain\Fulfilment\Enums\FailedDeliveryReason;

/**
 * Staff recording a courier return by hand (MarkShipmentReturned): who, why, and an optional
 * note. Carried on ShipmentReturned so the order's timeline row names the person and reason.
 */
final readonly class ManualReturn
{
    public function __construct(
        public FailedDeliveryReason $reason,
        public ?int $userId = null,
        public ?string $note = null,
    ) {}
}
