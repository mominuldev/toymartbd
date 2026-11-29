<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\DTOs;

use App\Domain\Fulfilment\Enums\FailedDeliveryReason;
use App\Support\Money;

/**
 * Staff recording a courier return by hand (MarkShipmentReturned): who, why, and an optional
 * note. Carried on ShipmentReturned so the order's timeline row names the person and reason.
 *
 * `returnCharge` is the courier's return charge staff typed (owner decision 2026-11-29). It is
 * used only when the provider's rate card sets none (zero) — RecordReturnToOrigin refuses a
 * typed charge against a rate-card charge, and ApplyCourierStatus never lets it override one.
 */
final readonly class ManualReturn
{
    public function __construct(
        public FailedDeliveryReason $reason,
        public ?int $userId = null,
        public ?string $note = null,
        public ?Money $returnCharge = null,
    ) {}
}
